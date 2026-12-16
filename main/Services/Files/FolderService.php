<?php

namespace Main\Services\Files;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\BucketStatus;
use Main\Entities\Folder;
use Main\Exceptions\NotFoundException;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\FolderRepository;
use Main\Requests\CachePolicyRequest;
use Main\Requests\FolderRequest;
use Main\Requests\PageRequest;
use Main\Services\Buckets\BucketService;
use Main\Utils\Db;
use Main\Utils\Like;

#[Singleton]
final class FolderService
{
    #[Autowired]
    private FolderRepository $repo;

    #[Autowired]
    private FileEntryRepository $fileRepo;

    #[Autowired]
    private BucketService $buckets;

    #[Autowired]
    private FileService $files;

    /** @return WrapResult<Folder> */
    public function getAll(string $bucketId, PageRequest $request): WrapResult
    {
        $where = [Qb::eq('bucket_id', $bucketId)];
        if ($request->search !== null && $request->search !== '') {
            $where[] = Qb::like('name', Like::contains($request->search), true);
        }

        return Wrapper::paginator(
            $this->repo->where(Qb::and(...$where))->orderBy('name'),
            $request->limit,
            $request->page,
        );
    }

    public function get(string $bucketId, string $name): Folder
    {
        $folder = $this->repo->findBy(Qb::and(
            Qb::eq('bucket_id', $bucketId),
            Qb::eq('name', $name),
        ));
        if ($folder === null) {
            throw new NotFoundException("Folder \"{$name}\" does not exist");

        }
        return $folder;
    }

    public function create(string $bucketId, FolderRequest $request): Folder
    {
        $this->requireActiveBucket($bucketId);

        $now = date('Y-m-d H:i:s P');

        $folder = new Folder();
        $folder->bucket_id = $bucketId;
        $folder->name = $request->name;
        $folder->public = $request->public;
        $folder->retention = $request->retention->value;
        $folder->created_at = $now;
        $folder->updated_at = $now;

        try {
            $folder->id = $this->repo->insert($folder);
        } catch (\Throwable $e) {
            if (Db::isUniqueViolation($e)) {
                ClientError::throw("Folder \"{$request->name}\" already exists", HttpCode::CONFLICT);
            }
            throw $e;
        }

        return $folder;
    }

    public function update(string $bucketId, string $name, FolderRequest $request): Folder
    {
        $folder = $this->get($bucketId, $name);

        $wasPublic = $folder->public;
        $wasRetention = $folder->retention;

        $folder->name = $request->name;
        $folder->public = $request->public;
        $folder->retention = $request->retention->value;
        $folder->updated_at = date('Y-m-d H:i:s P');

        try {
            $this->repo->update(
                [
                    'name' => $folder->name,
                    'public' => $folder->public,
                    'retention' => $folder->retention,
                    'updated_at' => $folder->updated_at,
                ],
                Qb::eq('id', $folder->id),
            );
        } catch (\Throwable $e) {
            if (Db::isUniqueViolation($e)) {
                ClientError::throw("Folder \"{$request->name}\" already exists", HttpCode::CONFLICT);
            }
            throw $e;
        }

        if ($wasPublic !== $folder->public) {
            $this->files->setPublicByFolder($bucketId, $folder->id, $folder->public);
        }
        if ($wasRetention !== $folder->retention) {
            $this->files->resetExpiryByFolder($bucketId, $folder->id, $request->retention);
        }

        return $folder;
    }

    public function setCachePolicy(string $bucketId, string $name, CachePolicyRequest $request): Folder
    {
        $folder = $this->get($bucketId, $name);

        $folder->cache_max_age = $request->maxAge;
        $folder->cache_visibility = $request->visibility?->value;
        $folder->updated_at = date('Y-m-d H:i:s P');

        $this->repo->update(
            [
                'cache_max_age' => $folder->cache_max_age,
                'cache_visibility' => $folder->cache_visibility,
                'updated_at' => $folder->updated_at,
            ],
            Qb::eq('id', $folder->id),
        );

        return $folder;
    }

    public function delete(string $bucketId, string $name): int
    {
        $folder = $this->get($bucketId, $name);
        $removed = $this->files->deleteByFolder($bucketId, $folder->id);
        $this->repo->delete(Qb::eq('id', $folder->id));

        return $removed;
    }

    private function requireActiveBucket(string $bucketId): void
    {
        $bucket = $this->buckets->get($bucketId);
        if ($bucket->status !== BucketStatus::ACTIVE->value) {
            ClientError::throw(
                'Bucket is not active, its status is ' . BucketStatus::from($bucket->status)->name,
                HttpCode::CONFLICT,
            );
        }
    }
}
