<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\Backend\Cache;
use Magento\Framework\Lock\Backend\Database;

/**
 * The "db" lock provider relies on the MySQL function GET_LOCK(); on Postgres the cache provider is used instead.
 */
class Lock extends Database
{
    public function __construct(
        ResourceConnection $resource,
        DeploymentConfig $deploymentConfig,
        private readonly EngineResolver $engineResolver,
        private readonly Cache $cacheLock,
        ?string $prefix = null
    ) {
        parent::__construct($resource, $deploymentConfig, $prefix);
    }

    public function lock(string $name, int $timeout = -1): bool
    {
        return $this->engineResolver->isPostgres()
            ? $this->cacheLock->lock($name, $timeout)
            : parent::lock($name, $timeout);
    }

    public function unlock(string $name): bool
    {
        return $this->engineResolver->isPostgres() ? $this->cacheLock->unlock($name) : parent::unlock($name);
    }

    public function isLocked(string $name): bool
    {
        return $this->engineResolver->isPostgres() ? $this->cacheLock->isLocked($name) : parent::isLocked($name);
    }
}
