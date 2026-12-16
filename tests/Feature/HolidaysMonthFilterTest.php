<?php

namespace Tests\Feature;

use App\Models\Holidays;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class HolidaysMonthFilterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);
    }

    public function test_holidays_page_renders_month_and_year_filter_controls()
    {
        $response = $this->get(route('holidays'));

        $response->assertStatus(200);
        $response->assertSee('Filter by Month');
        $response->assertSee('name="month"', false);
        $response->assertSee('name="year"', false);
        $response->assertSee('All Months');
    }

    public function test_month_filter_shows_matching_and_spanning_holidays_only()
    {
        Holidays::create([
            'HolidayName' => 'Filter Oct Only Holiday',
            'HolidayStartDate' => '2098-10-10',
            'HolidayEndDate' => '2098-10-12',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);

        Holidays::create([
            'HolidayName' => 'Filter Oct Nov Spanning Holiday',
            'HolidayStartDate' => '2098-10-30',
            'HolidayEndDate' => '2098-11-02',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);

        Holidays::create([
            'HolidayName' => 'Filter Nov 2097 Holiday',
            'HolidayStartDate' => '2097-11-15',
            'HolidayEndDate' => '2097-11-15',
            'for_hrms' => 1,
            'for_academic' => 0,
        ]);

        Holidays::create([
            'HolidayName' => 'Filter Dec 2098 Holiday',
            'HolidayStartDate' => '2098-12-25',
            'HolidayEndDate' => '2098-12-25',
            'for_hrms' => 0,
            'for_academic' => 1,
        ]);

        // Month-only filter: November across years
        $novAllYears = $this->get(route('holidays', ['month' => 11]));
        $novAllYears->assertStatus(200);
        $novAllYears->assertSee('Filter Oct Nov Spanning Holiday');
        $novAllYears->assertSee('Filter Nov 2097 Holiday');
        $novAllYears->assertDontSee('Filter Oct Only Holiday');
        $novAllYears->assertDontSee('Filter Dec 2098 Holiday');

        // Month + Year filter: November 2098 only
        $nov2098 = $this->get(route('holidays', ['month' => 11, 'year' => 2098]));
        $nov2098->assertStatus(200);
        $nov2098->assertSee('Filter Oct Nov Spanning Holiday');
        $nov2098->assertDontSee('Filter Nov 2097 Holiday');
        $nov2098->assertDontSee('Filter Oct Only Holiday');
        $nov2098->assertDontSee('Filter Dec 2098 Holiday');
    }

    public function test_empty_filtered_month_renders_no_data_found()
    {
        $response = $this->get(route('holidays', ['month' => 2, 'year' => 2099]));

        $response->assertStatus(200);
        $response->assertSee('No Data Found');
        $response->assertSee('Total: 0 Holiday(s)');
    }
}
