<?php

namespace Main\Services\Tokens;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\TokenStatus;
use Main\Entities\AccessToken;
use Main\Exceptions\NotFoundException;
use Main\Repositories\AccessTokenRepository;
use Main\Requests\AccessTokenRequest;
use Main\Requests\PageRequest;
use Main\Responses\AccessTokenSecretView;
use Main\Services\Buckets\BucketService;
use Main\Utils\Like;
use Main\Utils\TokenGenerator;

#[Singleton]
final class AccessTokenService
{
    #[Autowired]
    private AccessTokenRepository $repo;

    #[Autowired]
    private AccessTokenLookup $lookup;

    #[Autowired]
    private BucketService $bucketService;

    /** @return WrapResult<AccessToken> */
    public function getAll(string $bucketId, PageRequest $request): WrapResult
    {
        $where = [Qb::eq('bucket_id', $bucketId)];
        if ($request->search !== null && $request->search !== '') {
            $where[] = Qb::like('name', Like::contains($request->search), true);
        }

        return Wrapper::paginator(
            $this->repo->where(Qb::and(...$where))->orderBy('created_at DESC'),
            $request->limit,
            $request->page,
        );
    }

    /** @throws NotFoundException */
    public function get(string $bucketId, int $id): AccessToken
    {
        return $this->repo->findBy(Qb::and(
            Qb::eq('id', $id),
            Qb::eq('bucket_id', $bucketId),
        )) ?? throw new NotFoundException('Access token does not exist');
    }

    public function create(string $bucketId, AccessTokenRequest $request): AccessTokenSecretView
    {
        $this->bucketService->get($bucketId);

        $generated = TokenGenerator::generate();

        $model = new AccessToken();
        $model->bucket_id = $bucketId;
        $model->hash = $generated['hash'];
        $model->tail = $generated['tail'];
        $model->name = $request->name;
        $model->access = $request->access->value;
        $model->status = TokenStatus::ACTIVE->value;
        $model->expires_at = $this->expiryFrom($request->expiresInDays);
        $model->created_at = date('Y-m-d H:i:s P');
        $model->id = $this->repo->insert($model);

        return new AccessTokenSecretView(
            $generated['token'],
            $this->get($bucketId, $model->id),
        );
    }

    public function rotate(string $bucketId, int $id): AccessTokenSecretView
    {
        $model = $this->get($bucketId, $id);
        $generated = TokenGenerator::generate();

        $this->repo->update([
            'hash' => $generated['hash'],
            'tail' => $generated['tail'],
        ], Qb::eq('id', $id));
        // A rotation gives a new secret for the old one; the old must stop working now, not
        // when the cache entry expires.
        $this->lookup->forget($model->hash);

        return new AccessTokenSecretView(
            $generated['token'],
            $this->get($bucketId, $id),
        );
    }

    public function changeStatus(string $bucketId, int $id, TokenStatus $status): AccessToken
    {
        $model = $this->get($bucketId, $id);
        if ($model->status === $status->value) {
            ClientError::throw('Access token already has this status', HttpCode::CONFLICT);
        }

        $this->repo->update(['status' => $status->value], Qb::eq('id', $id));
        $this->lookup->forget($model->hash);

        return $this->get($bucketId, $id);
    }

    public function delete(string $bucketId, int $id): void
    {
        $model = $this->get($bucketId, $id);
        $this->repo->delete(Qb::eq('id', $id));
        $this->lookup->forget($model->hash);
    }

    private function expiryFrom(?int $days): ?string
    {
        if ($days === null) {
            return null;
        }
        return (new \DateTimeImmutable())
            ->add(new \DateInterval("P{$days}D"))
            ->format('Y-m-d H:i:s P');
    }
}
