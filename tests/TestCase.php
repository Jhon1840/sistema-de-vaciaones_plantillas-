<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app->make('db')->connection();
        if ($connection->getDriverName() !== 'pgsql' || $connection->getDatabaseName() !== 'repsol_test') {
            throw new RuntimeException('Unsafe database for tests: explicitly set DB_CONNECTION=pgsql and DB_DATABASE=repsol_test before running PHPUnit.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        // Compose injects APP_ENV=local for the running app; tests need Laravel's
        // unit-testing mode so framework middleware skips browser CSRF checks.
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
        putenv('APP_ENV=testing');

        parent::setUp();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function administrativeUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['active' => true, 'is_admin' => true]);
        DB::table('role_user')->insert([
            'role_id' => DB::table('roles')->where('key', 'system-admin')->soleValue('id'),
            'user_id' => $user->id,
        ]);

        return $user;
    }
}
