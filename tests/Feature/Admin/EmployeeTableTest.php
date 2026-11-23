<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_sorted_pages_preserve_filters_and_break_ties_consistently(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Operating company']);
        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'SCZ', 'name' => 'Santa Cruz']);
        for ($index = 1; $index <= 11; $index++) {
            $id = DB::table('employees')->insertGetId([
                'company_id' => $company,
                'employee_code' => sprintf('EMP-%02d', $index),
                'document_type' => 'CI',
                'first_name' => 'Ana',
                'first_surname' => 'Demo',
                'status' => 'ACTIVE',
            ]);
            DB::table('employee_profiles')->insert([
                'employee_id' => $id, 'branch_id' => $branch, 'full_name' => $index <= 2 ? 'Demo Z' : 'Demo A',
            ]);
        }

        $this->actingAs($this->administrativeUser())->withoutVite();
        $this->get('/admin/employees')->assertInertia(fn (Assert $page) => $page
            ->where('employees.per_page', 20)
            ->where('employees.data.0.employee_code', 'EMP-01')
        );

        $query = ['q' => 'Demo', 'branch' => (string) $branch, 'state' => 'ACTIVE', 'sort' => 'name', 'direction' => 'desc', 'per_page' => '10'];
        $response = $this->get('/admin/employees?'.http_build_query($query));
        $response->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'name')
            ->where('filters.direction', 'desc')
            ->where('employees.per_page', 10)
            ->where('employees.total', 11)
            ->has('employees.data', 10)
            ->where('employees.data.0.employee_code', 'EMP-01')
            ->where('employees.data.1.employee_code', 'EMP-02')
            ->where('employees.data.9.employee_code', 'EMP-10')
        );

        $next = $response->viewData('page')['props']['employees']['next_page_url'];
        parse_str(parse_url($next, PHP_URL_QUERY), $nextQuery);
        $this->assertSame($query + ['page' => '2'], $nextQuery);
        $this->get($next)->assertInertia(fn (Assert $page) => $page
            ->where('employees.current_page', 2)
            ->has('employees.data', 1)
            ->where('employees.data.0.employee_code', 'EMP-11')
        );

        $this->get('/admin/employees?'.http_build_query(['page' => 99] + $query))->assertRedirect($next);
    }

    public function test_unsupported_table_options_are_rejected(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Operating company']);
        $this->actingAs($this->administrativeUser())
            ->getJson('/admin/employees?sort=id&direction=other&per_page=1000')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort', 'direction', 'per_page']);
    }
}
