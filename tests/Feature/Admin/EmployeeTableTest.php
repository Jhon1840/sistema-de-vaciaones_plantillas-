<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $this->actingAs($this->administrativeUser());
        $initial = $this->get('/admin/employees')->assertOk()->assertViewIs('admin.employees');
        $this->assertSame(20, $initial->viewData('employees')->perPage());
        $initial->assertSeeInOrder(['EMP-01', 'EMP-02']);

        $query = ['q' => 'Demo', 'branch' => (string) $branch, 'state' => 'ACTIVE', 'sort' => 'name', 'direction' => 'desc', 'per_page' => '10'];
        $response = $this->get('/admin/employees?'.http_build_query($query));
        $response->assertOk()->assertSeeInOrder(['EMP-01', 'EMP-02', 'EMP-10']);
        $this->assertSame('name', $response->viewData('filters')['sort']);
        $this->assertSame('desc', $response->viewData('filters')['direction']);
        $page = $response->viewData('employees');
        $this->assertSame(10, $page->perPage());
        $this->assertSame(11, $page->total());
        $this->assertCount(10, $page->items());

        $next = $page->nextPageUrl();
        parse_str(parse_url($next, PHP_URL_QUERY), $nextQuery);
        $this->assertSame($query + ['page' => '2'], $nextQuery);
        $last = $this->get($next)->assertOk()->assertSee('EMP-11');
        $this->assertSame(2, $last->viewData('employees')->currentPage());
        $this->assertCount(1, $last->viewData('employees')->items());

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
