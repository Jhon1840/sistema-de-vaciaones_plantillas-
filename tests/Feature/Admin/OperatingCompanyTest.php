<?php

namespace Tests\Feature\Admin;

use App\Services\OperatingCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OperatingCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_the_configured_active_company_not_the_first_company(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        DB::table('companies')->insert(['code' => 'DEMO', 'legal_name' => 'Demo']);
        $companyId = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);

        $this->assertSame((int) $companyId, app(OperatingCompany::class)->id());
    }

    public function test_it_refuses_to_fall_back_when_the_configured_company_is_inactive(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        DB::table('companies')->insert(['code' => 'DEMO', 'legal_name' => 'Demo']);
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'LATCO', 'active' => false]);

        try {
            app(OperatingCompany::class)->id();
            $this->fail('Expected unavailable operating company.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
    }
}
