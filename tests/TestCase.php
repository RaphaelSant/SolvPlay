<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Trava de segurança: RefreshDatabase apaga o banco. Nunca rodar fora do banco de testes
     * (ex.: com `php artisan config:cache` ativo, o phpunit.xml é ignorado).
     * Chamado pelo RefreshDatabase antes de migrar.
     */
    protected function beforeRefreshingDatabase()
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($db, '_test') && $db !== ':memory:') {
            throw new RuntimeException("Banco [{$db}] não é de teste. Rode `php artisan config:clear` antes de `php artisan test`.");
        }
    }
}
