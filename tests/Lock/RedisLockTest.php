<?php

declare(strict_types=1);
/**
 * This file is part of friendsofhyperf/components.
 *
 * @link     https://github.com/friendsofhyperf/components
 * @document https://github.com/friendsofhyperf/components/blob/main/README.md
 * @contact  huangdijia@gmail.com
 */
use FriendsOfHyperf\Lock\Driver\LuaScripts;
use FriendsOfHyperf\Lock\Driver\RedisLock;
use Hyperf\Redis\RedisProxy;
use Mockery as m;

test('can acquire lock with expiration', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('set')->with('test_lock', m::any(), ['NX', 'EX' => 60])->andReturn(true);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->acquire();

    expect($result)->toBeTrue();
});

test('can acquire lock without expiration', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('setNX')->with('test_lock', m::any())->andReturn(true);

    $lock = new class('test_lock', 0, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->acquire();

    expect($result)->toBeTrue();
});

test('acquire returns false when lock already exists', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('setNX')->with('test_lock', m::any())->andReturn(false);

    $lock = new class('test_lock', 0, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->acquire();

    expect($result)->toBeFalse();
});

test('can release lock successfully', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('eval')->with(LuaScripts::releaseLock(), ['test_lock', 'owner123'], 1)->andReturn(1);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->release();

    expect($result)->toBeTrue();
});

test('release returns false when script returns 0', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('eval')->with(LuaScripts::releaseLock(), ['test_lock', 'owner123'], 1)->andReturn(0);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->release();

    expect($result)->toBeFalse();
});

test('can force release lock', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('del')->with('test_lock')->andReturn(1);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $lock->forceRelease();

    expect(true)->toBeTrue(); // Just verify no exception is thrown
});

test('get current owner returns owner value', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('get')->with('test_lock')->andReturn('owner456');

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }

        public function testGetCurrentOwner()
        {
            return $this->getCurrentOwner();
        }
    };

    $lock->setStore($redis);
    $result = $lock->testGetCurrentOwner();

    expect($result)->toBe('owner456');
});

test('get method executes callback and releases lock', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('setNX')->with('test_lock', m::any())->andReturn(true);
    $redis->shouldReceive('eval')->with(m::any(), m::any(), m::any())->andReturn(1);

    $lock = new class('test_lock', 0, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $callbackExecuted = false;

    $result = $lock->get(function () use (&$callbackExecuted) {
        $callbackExecuted = true;
        return 'callback_result';
    });

    expect($result)->toBe('callback_result');
    expect($callbackExecuted)->toBeTrue();
});

test('get method returns false when lock cannot be acquired', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('setNX')->with('test_lock', m::any())->andReturn(false);

    $lock = new class('test_lock', 0, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->get();

    expect($result)->toBeFalse();
});

test('can refresh lock successfully', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('eval')->with(LuaScripts::refreshLock(), ['test_lock', 'owner123', 60], 1)->andReturn(1);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->refresh();

    expect($result)->toBeTrue();
});

test('refresh with custom ttl uses provided value', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('eval')->with(LuaScripts::refreshLock(), ['test_lock', 'owner123', 120], 1)->andReturn(1);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->refresh(120);

    expect($result)->toBeTrue();
});

test('refresh returns false when script returns 0', function () {
    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('eval')->with(LuaScripts::refreshLock(), ['test_lock', 'owner123', 60], 1)->andReturn(0);

    $lock = new class('test_lock', 60, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->refresh();

    expect($result)->toBeFalse();
});

test('refresh returns false when ttl is zero or negative', function () {
    $redis = m::mock(RedisProxy::class);

    $lock = new class('test_lock', 0, 'owner123') extends RedisLock {
        public function __construct(string $name, int $seconds, ?string $owner = null)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner ?? 'default';
        }

        public function setStore($store): void
        {
            $this->store = $store;
        }
    };

    $lock->setStore($redis);
    $result = $lock->refresh();

    expect($result)->toBeFalse();
});

test('redis client prefixes apply consistently to lock scripts', function (string $prefix, int $seconds) {
    $client = new Redis();
    try {
        $connected = $client->connect('127.0.0.1', 6379, 1.0);
    } catch (RedisException) {
        $connected = false;
    }
    if (! $connected) {
        $this->markTestSkipped('A local Redis server is required.');
    }
    $client->setOption(Redis::OPT_PREFIX, $prefix);
    $name = 'lock:test:' . bin2hex(random_bytes(16));

    $redis = m::mock(RedisProxy::class);
    $redis->shouldReceive('set')->andReturnUsing(fn (...$args) => $client->set(...$args));
    $redis->shouldReceive('setNX')->andReturnUsing(fn (...$args) => $client->setNX(...$args));
    $redis->shouldReceive('eval')->andReturnUsing(fn (...$args) => $client->eval(...$args));

    $lock = new class($name, $seconds, 'owner123', $redis) extends RedisLock {
        public function __construct(string $name, int $seconds, string $owner, $store)
        {
            $this->name = $name;
            $this->seconds = $seconds;
            $this->owner = $owner;
            $this->store = $store;
        }
    };
    $lockClass = $lock::class;
    $other = new $lockClass($name, $seconds, 'other-owner', $redis);

    try {
        expect($lock->acquire())->toBeTrue();
        expect($client->get($name))->toBe('owner123');
        expect($other->refresh(120))->toBeFalse();
        expect($other->release())->toBeFalse();
        expect($client->get($name))->toBe('owner123');
        expect($lock->refresh(120))->toBeTrue();
        expect($client->ttl($name))->toBeGreaterThan(0);
        expect($lock->release())->toBeTrue();
        expect($client->get($name))->toBeFalse();
    } finally {
        $client->del($name);
        $client->close();
    }
})->with([
    ['', 60],
    ['redis-prefix:', 60],
    ['redis-prefix:', 0],
]);
