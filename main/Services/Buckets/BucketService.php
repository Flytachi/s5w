<?php

namespace Main\Services\Buckets;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\BucketStatus;
use Main\Dto\CacheVisibility;
use Main\Entities\Bucket;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BucketRepository;
use Main\Requests\BucketRequest;
use Main\Requests\CachePolicyRequest;
use Main\Requests\PageRequest;
use Main\Services\Tokens\AccessTokenLookup;
use Main\Utils\Db;
use Main\Utils\Like;

#[Singleton]
final class BucketService
{
    #[Autowired]
    private BucketRepository $repo;

    #[Autowired]
    private BucketProvisioner $provisioner;

    #[Autowired]
    private AccessTokenLookup $tokens;

    /** @return WrapResult<Bucket> */
    public function getAll(PageRequest $request): WrapResult
    {
        $search = $request->search === null || $request->search === ''
            ? null
            : Qb::or(
                Qb::like('name', Like::contains($request->search), true),
                Qb::like('description', Like::contains($request->search), true),
            );

        return Wrapper::paginator(
            $this->repo->where($search)->orderBy('created_at DESC'),
            $request->limit,
            $request->page,
        );
    }

    public function find(string $id): ?Bucket
    {
        return $this->repo->findById($id);
    }

    /** @throws NotFoundException */
    public function get(string $id): Bucket
    {
        return $this->find($id) ?? throw new NotFoundException("Bucket \"{$id}\" does not exist");
    }

    public function create(BucketRequest $request): Bucket
    {
        $now = date('Y-m-d H:i:s P');

        $model = new Bucket();
        $model->name = $request->name;
        $model->description = $request->description;
        $model->quota_bytes = $request->quotaBytes;
        $model->status = BucketStatus::CREATED->value;
        $model->created_at = $now;
        $model->updated_at = $now;

        try {
            $model->id = $this->repo->insert($model);
        } catch (\Throwable $e) {
            if (Db::isUniqueViolation($e)) {
                ClientError::throw('Bucket name is already in use', HttpCode::CONFLICT);
            }
            throw $e;
        }

        $this->provisioner->provision($model->id);

        return $model;
    }

    public function update(string $id, BucketRequest $request): Bucket
    {
        $model = $this->get($id);

        if ($request->quotaBytes < $model->used_bytes) {
            ClientError::throw(
                "New quota of {$request->quotaBytes} bytes is below the {$model->used_bytes} bytes already stored",
                HttpCode::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            // Only these columns: used_bytes and status move under other requests meanwhile.
            $this->repo->update([
                'name' => $request->name,
                'description' => $request->description,
                'quota_bytes' => $request->quotaBytes,
                'updated_at' => date('Y-m-d H:i:s P'),
            ], Qb::eq('id', $id));
        } catch (\Throwable $e) {
            if (Db::isUniqueViolation($e)) {
                ClientError::throw('Bucket name is already in use', HttpCode::CONFLICT);
            }
            throw $e;
        }

        return $this->get($id);
    }

    public function setCachePolicy(string $id, CachePolicyRequest $request): Bucket
    {
        $this->get($id);
        $this->repo->update([
            'cache_max_age' => $request->maxAge,
            'cache_visibility' => ($request->visibility ?? CacheVisibility::SHARED)->value,
            'updated_at' => date('Y-m-d H:i:s P'),
        ], Qb::eq('id', $id));

        return $this->get($id);
    }

    public function delete(string $id): void
    {
        $this->get($id);
        $this->repo->update([
            'status' => BucketStatus::PENDING->value,
            'updated_at' => date('Y-m-d H:i:s P'),
        ], Qb::eq('id', $id));

        // The bucket's tokens go by cascade in the database, but the cache is not indexed by
        // bucket — and a token of a deleted bucket living on for a minute is access to what
        // is gone. Everything is dropped: tokens are few, a bucket deletion rare. The purge
        // is asynchronous, and a request arriving before the rows are gone can put a token
        // back — so the purge clears the cache once more, after the delete.
        $this->tokens->forgetAll();
        $this->provisioner->purge($id);
    }
}
