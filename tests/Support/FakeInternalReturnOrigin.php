<?php

namespace Tests\Support;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\User;
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Services\InternalReturn\Support\InternalReturnOrigins;

/** Origem de teste ("test_origin"): registra os callbacks recebidos. */
class FakeInternalReturnOrigin implements InternalReturnOrigin
{
    public const KEY = 'test_origin';

    /** @var list<array{0: string, 1: int, 2?: mixed}> */
    public static array $calls = [];

    public static bool $resumes = true;

    /** @var \Illuminate\Support\Collection<int, User> */
    public static \Illuminate\Support\Collection $dispatchers;

    public static function install(): void
    {
        self::$calls       = [];
        self::$resumes     = true;
        self::$dispatchers = collect();
        app()->instance(InternalReturnOrigins::class, new InternalReturnOrigins(app(), [self::class]));
        app()->forgetScopedInstances();
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Origem de teste';
    }

    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        return '/teste/' . $ref->id;
    }

    public function dispatchers(): \Illuminate\Support\Collection
    {
        return self::$dispatchers;
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
        self::$calls[] = ['delivered', $ref->id];
    }

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
        self::$calls[] = ['closed', $ref->id, $mode];
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
        self::$calls[] = ['cancelled', $ref->id, $as];
    }

    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        self::$calls[] = ['resumed', $ref->id, $user->id];

        return self::$resumes;
    }
}
