<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Database;

use ExamHub\SharedKernel\Config\ServiceConfig;
use PDO;

final class LogDbConnection
{
    private ?PDO $pdo = null;

    public function __construct(private ServiceConfig $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $this->pdo = MysqlPdoFactory::create(
            $this->config->logDbHost,
            $this->config->logDbPort,
            $this->config->logDbName,
            $this->config->logDbUser,
            $this->config->logDbPass,
            $this->config->logDbSslMode,
            $this->config->logDbSslCa,
        );

        return $this->pdo;
    }
}
