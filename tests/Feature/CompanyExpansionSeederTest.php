<?php

use App\Models\Company;
use App\Models\FareRule;
use App\Models\Fleet;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\StaffUser;
use App\Models\Stop;
use App\Models\User;
use App\Support\PlaceGroups;
use Database\Seeders\CompanyExpansionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// 2026-11-29 (user): Bachelor and Mindanao Star join on the source company's roads, with their own staff, stops,
// routes, fares and buses. Fixture names are made up.

function cesSource(): Company
{
    $company = Company::create(['company_name' => 'Davao Metro Shuttle', 'baggage_fee_small' => 20, 'baggage_fee_medium' => 40, 'baggage_fee_large' => 80]);
    // Two roads from one terminal: south to Digos (Mindanao Star) and north to Tagum (Bachelor).
    $ecoland = Stop::create(['stop_name' => 'Ecoland Terminal', 'latitude' => 7.0555, 'longitude' => 125.6010, 'municipality' => 'Davao City', 'company_id' => $company->company_id]);
    foreach ([['Ecoland to Digos', 'Digos Terminal', 6.7497, 125.3572, 55], ['Ecoland Terminal To Tagum Terminal', 'Tagum Terminal', 7.4478, 125.8078, 55]] as [$routeName, $endName, $lat, $lng, $km]) {
        $route = Route::create(['route_name' => $routeName, 'origin' => 'Ecoland', 'destination' => $endName, 'company_id' => $company->company_id]);
        $end = Stop::create(['stop_name' => $endName, 'latitude' => $lat, 'longitude' => $lng, 'municipality' => 'Davao City', 'company_id' => $company->company_id]);
        RouteStop::create(['route_id' => $route->route_id, 'stop_id' => $ecoland->stop_id, 'stop_order' => 1, 'distance_from_origin_km' => 0, 'stop_type' => 'terminal', 'scheduled_offset_min' => 0]);
        RouteStop::create(['route_id' => $route->route_id, 'stop_id' => $end->stop_id, 'stop_order' => 2, 'distance_from_origin_km' => $km, 'stop_type' => 'terminal', 'scheduled_offset_min' => $km]);
    }
    FareRule::create(['company_id' => $company->company_id, 'vehicle_class' => 'aircon', 'service_type' => 'regular', 'seat_type' => 'seated', 'status' => 'active', 'base_fare' => 12, 'fare_per_km' => 2.45, 'base_distance_km' => 5]);

    return $company;
}

it('adds Bachelor and Mindanao Star with staff, copied routes and fares, and three numbered buses each', function () {
    $source = cesSource();
    putenv('SEED_STAFF_EMAIL=owner@example.com');

    $this->seed(CompanyExpansionSeeder::class);

    // 2026-11-29 (user): Bachelor runs north and east (here Tagum), Mindanao Star south (Digos).
    foreach (['Bachelor' => ['B', 'Ecoland Terminal To Tagum Terminal'], 'Mindanao Star' => ['MS', 'Ecoland to Digos']] as $name => [$prefix, $serves]) {
        $company = Company::where('company_name', $name)->firstOrFail();
        $roles = StaffUser::where('company_id', $company->company_id)->with('user')->get()->groupBy(fn ($s) => $s->user->role)->map->count();
        expect($roles->all())->toEqual(['operator' => 1, 'driver' => 2, 'conductor' => 2]);
        expect(StaffUser::where('company_id', $company->company_id)->whereHas('user', fn ($q) => $q->where('role', 'operator'))->value('is_company_admin'))->toBeTrue();
        expect(User::whereIn('user_id', StaffUser::where('company_id', $company->company_id)->pluck('user_id'))->pluck('email')->every(fn ($e) => str_starts_with($e, 'owner+') && str_ends_with($e, '@example.com')))->toBeTrue();

        expect(Route::where('company_id', $company->company_id)->pluck('route_name')->all())->toBe([$serves]);
        $route = Route::where('company_id', $company->company_id)->firstOrFail();
        expect($route->route_name)->toBe($serves)
            ->and(RouteStop::where('route_id', $route->route_id)->count())->toBe(2)
            ->and(Stop::where('company_id', $company->company_id)->count())->toBe(2);

        expect(Fleet::where('company_id', $company->company_id)->orderBy('body_no')->pluck('body_no')->all())->toBe([$prefix.'-0001', $prefix.'-0002', $prefix.'-0003']);
        expect(Fleet::where('company_id', $company->company_id)->first()->fleetRoutes()->pluck('route_id')->all())->toBe([$route->route_id]);
        expect(FareRule::where('company_id', $company->company_id)->count())->toBe(1)
            ->and((float) $company->baggage_fee_small)->toEqual(20.0);
    }

    // The three companies' Ecoland stops are one place for passengers.
    $ecoland = Stop::where('stop_name', 'Ecoland Terminal')->orderBy('stop_id')->pluck('stop_id');
    expect($ecoland)->toHaveCount(3)
        ->and(app(PlaceGroups::class)->membersOf($ecoland[1]))->toEqualCanonicalizing($ecoland->all());

    // Running it again changes nothing.
    $this->seed(CompanyExpansionSeeder::class);
    expect(Company::count())->toBe(3)->and(Fleet::count())->toBe(6);
    putenv('SEED_STAFF_EMAIL');
});
