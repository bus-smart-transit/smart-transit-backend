<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\FareRule;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Services\FleetService;
use App\Services\StaffService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 2026-11-29 (user): two more bus companies, Bachelor and Mindanao Star, on the same roads as the source company
 * (Davao Metro Shuttle by default). Each company gets:
 *  - an Operator (company admin), 2 Drivers and 2 Chauffeurs (made-up names, text messages off);
 *  - its own copy of the source company's routes it serves (`routes`: words of the route name; 2026-11-29, user:
 *    Bachelor runs north and east, Mindanao Star south), with its own stops at the same places (the passenger sees one
 *    place per stop: PlaceGroups), the road line copied (no routing-engine call), and the source company's general fares
 *    and baggage prices;
 *  - 3 buses on all those routes, with automatic body numbers (B-0001, MS-0001).
 *
 * Accounts are made through StaffService and buses through FleetService, as the Admin and Operator forms make them.
 * Idempotent: a company that already exists is left alone.
 *
 * Run: SEED_STAFF_EMAIL=you@gmail.com SEED_STAFF_PASSWORD=... php artisan db:seed --class=CompanyExpansionSeeder --force
 * SEED_STAFF_EMAIL is required: each account gets a "+" address of it (you+bachelor.operator@gmail.com), so the login
 * codes reach that inbox and no stranger's.
 */
class CompanyExpansionSeeder extends Seeder
{
    /** @var array<string, array{operator: string, drivers: list<string>, chauffeurs: list<string>, buses: list<array{0: string, 1: string, 2: int}>}> */
    public const COMPANIES = [
        'Bachelor' => [
            'slug' => 'bachelor',
            'routes' => ['Mati', 'Nabunturan', 'Tagum', 'Cateel'],
            'operator' => 'Gerardo Lumapas',
            'drivers' => ['Ramil Sarmiento', 'Jerome Abellana'],
            'chauffeurs' => ['Arnel Cabahug', 'Kristine Joy Lagura'],
            // plate, class, seats
            'buses' => [['KBL-4821', 'aircon', 45], ['NBA-7315', 'aircon', 45], ['LBX-2964', 'ordinary', 49]],
        ],
        'Mindanao Star' => [
            'slug' => 'mindanaostar',
            'routes' => ['Digos'],
            'operator' => 'Maricel Tumulak',
            'drivers' => ['Dennis Villaflores', 'Joel Pacana'],
            'chauffeurs' => ['Rhea Mae Ampong', 'Ronnie Bacalso'],
            'buses' => [['MDT-3048', 'aircon', 45], ['RSV-6619', 'aircon', 45], ['JTS-8250', 'ordinary', 49]],
        ],
    ];

    public function run(): void
    {
        $base = trim((string) env('SEED_STAFF_EMAIL', ''));
        if (! str_contains($base, '@')) {
            throw new RuntimeException('Set SEED_STAFF_EMAIL to an inbox you own; each account gets a "+" address of it.');
        }
        $password = (string) env('SEED_STAFF_PASSWORD', 'password123');
        $source = Company::whereRaw('LOWER(company_name) = ?', [mb_strtolower((string) env('SEED_SOURCE_COMPANY', 'Davao Metro Shuttle'))])->first();
        if (! $source) {
            throw new RuntimeException('The source company (SEED_SOURCE_COMPANY) was not found.');
        }

        foreach (self::COMPANIES as $name => $plan) {
            if (Company::whereRaw('LOWER(company_name) = ?', [mb_strtolower($name)])->exists()) {
                $this->command?->warn("{$name} already exists: left alone.");

                continue;
            }
            DB::transaction(fn () => $this->addCompany($name, $plan, $source, $base, $password));
            $this->command?->info("{$name} added.");
        }
    }

    private function addCompany(string $name, array $plan, Company $source, string $base, string $password): void
    {
        $staff = app(StaffService::class);
        $email = fn (string $who) => preg_replace('/@/', '+'.$plan['slug'].'.'.$who.'@', $base, 1);
        $phone = fn (int $n) => sprintf('0917%07d', crc32($plan['slug']) % 1000 * 1000 + $n);
        $account = fn (string $role, string $person, string $who, int $n, array $extra = []) => $staff->createStaffAccount([
            'role' => $role, 'name' => $person, 'email' => $email($who), 'username' => $plan['slug'].'.'.$who,
            'password' => $password, 'phone_num' => $phone($n), 'address' => 'Davao City', 'birth_date' => '1988-05-1'.$n,
            'company_name' => $name,
        ] + $extra, 'admin');

        // The Operator first: it creates the company (found by name) and owns the buses.
        $operator = $account('operator', $plan['operator'], 'operator', 1)['profile'];
        $operator->forceFill(['is_company_admin' => true])->save();
        $company = Company::findOrFail($operator->company_id);
        $company->forceFill([
            'baggage_fee_small' => $source->baggage_fee_small, 'baggage_fee_medium' => $source->baggage_fee_medium, 'baggage_fee_large' => $source->baggage_fee_large,
        ])->save();
        foreach ($plan['drivers'] as $i => $person) {
            $account('driver', $person, 'driver'.($i + 1), 2 + $i);
        }
        foreach ($plan['chauffeurs'] as $i => $person) {
            $account('conductor', $person, 'chauffeur'.($i + 1), 4 + $i);
        }

        $routeIds = $this->copyRoutes($source, $company, $plan['routes']);
        $this->copyFares($source, $company, $routeIds);

        $fleets = app(FleetService::class);
        foreach ($plan['buses'] as [$plate, $class, $seats]) {
            $fleets->registerFleet([
                'plate_number' => $plate, 'seated_capacity' => $seats, 'standing_capacity' => 0, 'fleet_type' => 'public', 'vehicle_class' => $class,
                'operating_start_time' => '05:00', 'operating_end_time' => '21:00',
                'routes' => array_map(fn (int $routeId) => ['route_id' => $routeId, 'start_time' => '05:00', 'end_time' => '21:00'], array_values($routeIds)),
            ], (int) $operator->company_user_id);
        }
    }

    /**
     * Every route of the source company, with its own stops (one copy per source stop, at the same place) and the
     * same road line.
     *
     * @return array<int, int> source route id => new route id
     */
    private function copyRoutes(Company $source, Company $company, array $serves): array
    {
        $stopMap = [];
        $routeMap = [];
        $pattern = '/\b('.implode('|', array_map(fn (string $word) => preg_quote($word, '/'), $serves)).')\b/i';
        foreach (Route::where('company_id', $source->company_id)->orderBy('route_id')->get() as $route) {
            if (! preg_match($pattern, (string) $route->route_name)) {
                continue; // a route this company does not run
            }
            $copy = $route->replicate(['route_geometry']);
            $copy->company_id = $company->company_id;
            $copy->save();
            DB::table('routes')->where('route_id', $copy->route_id)->update([
                'route_geometry' => DB::raw('(SELECT r2.route_geometry FROM routes r2 WHERE r2.route_id = '.(int) $route->route_id.')'),
            ]);
            $routeMap[(int) $route->route_id] = (int) $copy->route_id;

            foreach (RouteStop::where('route_id', $route->route_id)->orderBy('stop_order')->get() as $routeStop) {
                $stopId = (int) $routeStop->stop_id;
                if (! isset($stopMap[$stopId])) {
                    $stop = Stop::findOrFail($stopId);
                    $newStop = $stop->replicate(['stop_code']);
                    $newStop->company_id = $company->company_id;
                    $newStop->stop_code = null; // a new code is made from the name
                    $newStop->save();
                    $stopMap[$stopId] = (int) $newStop->stop_id;
                }
                $rs = $routeStop->replicate();
                $rs->route_id = $copy->route_id;
                $rs->stop_id = $stopMap[$stopId];
                $rs->save();
            }
        }

        return $routeMap;
    }

    /** The source company's fares that are not tied to one bus (route fares follow their route copy). */
    private function copyFares(Company $source, Company $company, array $routeMap): void
    {
        foreach (FareRule::where('company_id', $source->company_id)->whereNull('fleet_id')->where('status', 'active')->get() as $rule) {
            if ($rule->route_id !== null && ! isset($routeMap[(int) $rule->route_id])) {
                continue;
            }
            $copy = $rule->replicate();
            $copy->company_id = $company->company_id;
            $copy->route_id = $rule->route_id !== null ? $routeMap[(int) $rule->route_id] : null;
            $copy->note = 'Copied from '.$source->company_name.' general fare (2026-11-29)';
            $copy->save();
        }
    }
}
