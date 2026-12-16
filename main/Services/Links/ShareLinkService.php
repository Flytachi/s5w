<?php

namespace Main\Services\Links;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\Disposition;
use Main\Dto\LinkPayload;
use Main\Dto\LinkPurge;
use Main\Entities\Bucket;
use Main\Entities\FileEntry;
use Main\Entities\ShareLink;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BucketRepository;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\ShareLinkRepository;
use Main\Requests\PageRequest;
use Main\Requests\ShareLinkRequest;
use Main\Responses\ShareLinkView;
use Main\Services\Files\FileService;
use Main\Utils\Like;

#[Singleton]
final class ShareLinkService
{
    #[Autowired]
    private ShareLinkRepository $repo;

    #[Autowired]
    private BucketRepository $buckets;

    #[Autowired]
    private FileEntryRepository $fileRepo;

    #[Autowired]
    private FileService $files;

    #[Autowired]
    private LinkSigner $signer;

    public function issue(
        string $bucketId,
        string $slug,
        ShareLinkRequest $request,
        string $baseUrl,
    ): ShareLinkView {
        $file = $this->files->get($bucketId, $slug);
        $bucket = $this->requireBucket($bucketId);

        $expiresAt = time() + $request->ttl;
        $stateful = $request->revocable || $request->maxDownloads !== null;

        if (!$stateful) {
            $token = $this->signer->sign(new LinkPayload(
                fileId: $file->id,
                expiresAt: $expiresAt,
                attachment: $request->disposition->isAttachment(),
                epoch: $bucket->link_epoch,
            ));

            return ShareLinkView::stateless(
                $this->url($baseUrl, $token),
                $this->format($expiresAt),
                $request->disposition,
                $file,
            );
        }

        $link = new ShareLink();
        $link->bucket_id = $bucketId;
        $link->file_id = $file->id;
        $link->expires_at = $this->format($expiresAt);
        $link->max_downloads = $request->maxDownloads;
        $link->disposition = $request->disposition->value;
        $link->note = $request->note;
        $link->created_at = date('Y-m-d H:i:s P');
        $link->id = $this->repo->insert($link);

        return ShareLinkView::from($link, $this->urlFor($baseUrl, $link, $bucket->link_epoch), $file);
    }

    /**
     * Checks a link without counting anything: the answer may be a 304, which carries not
     * a byte and is no download.
     */
    public function peek(int $id, int $fileId): ShareLink
    {
        $link = $this->repo->findBy(Qb::eq('id', $id));

        if ($link === null || !$this->usable($link, $fileId)) {
            throw new NotFoundException('Link has been revoked or has reached its download limit');
        }

        return $link;
    }

    public function consume(int $id, int $fileId): ShareLink
    {
        $link = null;

        $this->repo->db()->transaction(function () use ($id, $fileId, &$link): void {
            $link = $this->repo->where(Qb::eq('id', $id))->forBy('UPDATE')->find();

            if ($link === null || !$this->usable($link, $fileId)) {
                throw new NotFoundException('Link has been revoked or has reached its download limit');
            }

            if ($link->max_downloads !== null) {
                $link->downloads++;
                $this->repo->update(['downloads' => $link->downloads], Qb::eq('id', $id));
            }
        });

        return $link;
    }

    private function usable(ShareLink $link, int $fileId): bool
    {
        return $link->file_id === $fileId
            && !$link->revoked
            && strtotime($link->expires_at) > time()
            && ($link->max_downloads === null || $link->downloads < $link->max_downloads);
    }

    public function getAll(string $bucketId, PageRequest $request, string $baseUrl): WrapResult
    {
        $epoch = $this->requireBucket($bucketId)->link_epoch;

        $where = [Qb::eq('bucket_id', $bucketId)];
        $search = $this->searchCondition($request->search);
        if ($search !== null) {
            $where[] = $search;
        }

        $page = Wrapper::paginator(
            $this->repo->where(Qb::and(...$where))->orderBy('created_at DESC, id DESC'),
            $request->limit,
            $request->page,
        );

        /** @var ShareLink[] $links */
        $links = $page->data;
        $files = $this->filesOf($links);

        // A file goes with its links (CASCADE), so every link has its file; a row without one —
        // a race with a deletion right now — is left out of the answer.
        $data = [];
        foreach ($links as $link) {
            if (isset($files[$link->file_id])) {
                $data[] = ShareLinkView::from($link, $this->urlFor($baseUrl, $link, $epoch), $files[$link->file_id]);
            }
        }

        return new WrapResult($page->meta, $data);
    }

    /**
     * The files of a page of links — in one query, not one per link.
     *
     * @param ShareLink[] $links
     * @return array<int, FileEntry> by the file's internal id
     */
    public function filesOf(array $links): array
    {
        $files = [];
        if ($links !== []) {
            $ids = array_values(array_unique(array_column($links, 'file_id')));
            foreach ($this->fileRepo->findAllBy(Qb::in('id', $ids)) as $file) {
                $files[$file->id] = $file;
            }
        }

        return $files;
    }

    /**
     * The search of links — one for the API and the panel: a substring of the note or of the
     * file's name, case-insensitive. An empty string — no filter.
     */
    public function searchCondition(?string $search): ?Qb
    {
        $search = trim((string) $search);
        if ($search === '') {
            return null;
        }
        $needle = Like::contains($search);

        return Qb::or(
            Qb::like('note', $needle, true),
            Qb::raw(
                sprintf(
                    'EXISTS (SELECT 1 FROM %s f WHERE f.id = file_id AND f.name ILIKE :search)',
                    $this->fileRepo->originTable(),
                ),
                ['search' => $needle],
            ),
        );
    }

    /**
     * @return ShareLinkView[]
     */
    public function forFile(string $bucketId, string $slug, string $baseUrl, int $limit = 20): array
    {
        $file = $this->files->get($bucketId, $slug);
        $epoch = $this->requireBucket($bucketId)->link_epoch;

        $links = $this->repo
            ->where(Qb::and(Qb::eq('bucket_id', $bucketId), Qb::eq('file_id', $file->id)))
            ->orderBy('created_at DESC, id DESC')
            ->limit($limit)
            ->findAll();

        return array_map(
            fn(ShareLink $link) => ShareLinkView::from($link, $this->urlFor($baseUrl, $link, $epoch), $file),
            $links,
        );
    }

    public function purge(string $bucketId, LinkPurge $state): int
    {
        $now = date('Y-m-d H:i:s P');

        $where = Qb::and(
            Qb::eq('bucket_id', $bucketId),
            match ($state) {
                LinkPurge::REVOKED => Qb::eq('revoked', true),
                LinkPurge::EXPIRED => Qb::and(Qb::eq('revoked', false), Qb::lte('expires_at', $now)),
            },
        );

        $ids = array_column($this->repo->findAllBy($where), 'id');
        if ($ids === []) {
            return 0;
        }

        $this->repo->delete(Qb::in('id', $ids));

        return count($ids);
    }

    public function revoke(string $bucketId, int $id): void
    {
        $link = $this->repo->findBy(Qb::and(Qb::eq('id', $id), Qb::eq('bucket_id', $bucketId)));
        if ($link === null) {
            throw new NotFoundException('Share link does not exist');
        }

        $this->repo->update(['revoked' => true], Qb::eq('id', $id));
    }

    public function revokeAll(string $bucketId): int
    {
        $epoch = $this->requireBucket($bucketId)->link_epoch + 1;
        // The epoch kills every address issued so far, the unlisted ones included. The
        // listed rows are marked as well: otherwise they would still count as active,
        // and the panel would sign their addresses again with the new epoch — a link
        // revoked by "revoke all" coming back to life on a copy.
        $this->repo->db()->transaction(function () use ($bucketId, $epoch): void {
            $this->buckets->update(
                ['link_epoch' => $epoch, 'updated_at' => date('Y-m-d H:i:s P')],
                Qb::eq('id', $bucketId),
            );
            $this->repo->update(
                ['revoked' => true],
                Qb::and(Qb::eq('bucket_id', $bucketId), Qb::raw('NOT revoked')),
            );
        });

        return $epoch;
    }

    private function requireBucket(string $bucketId): Bucket
    {
        return $this->buckets->findById($bucketId) ?? throw new NotFoundException('Bucket does not exist');
    }

    public function urlFor(string $baseUrl, ShareLink $link, int $epoch): string
    {
        return $this->url($baseUrl, $this->signer->sign(new LinkPayload(
            fileId: $link->file_id,
            expiresAt: (int) strtotime($link->expires_at),
            attachment: Disposition::from($link->disposition)->isAttachment(),
            epoch: $epoch,
            jti: $link->id,
        )));
    }

    private function url(string $baseUrl, string $token): string
    {
        return rtrim($baseUrl, '/') . '/t/' . $token;
    }

    private function format(int $timestamp): string
    {
        return date('Y-m-d H:i:s P', $timestamp);
    }
}
