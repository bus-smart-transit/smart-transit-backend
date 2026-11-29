<?php

use App\Models\Company;
use App\Models\Fleet;
use App\Models\StaffUser;
use App\Models\User;
use App\Support\BodyNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// 2026-11-29 (user): a new bus gets its body number automatically from the company's initials: B-0001, MS-0001.

function bnOperator(string $companyName): User
{
    $user = User::create(['username' => 'bn'.Str::random(8), 'email' => Str::random(8).'@example.com', 'password' => bcrypt('password123'), 'role' => 'operator']);
    $company = Company::create(['company_name' => $companyName]);
    StaffUser::create([
        'user_id' => $user->user_id, 'company_user_uuid' => (string) Str::uuid(), 'name' => 'Bn Operator', 'phone_num' => '09170000071', 'address' => 'x',
        'company_id' => $company->company_id, 'is_company_admin' => true,
    ]);

    return $user->fresh();
}

function bnAddBus($test, User $operator, array $extra = [])
{
    return $test->actingAs($operator)->postJson('/api/operator/fleets', array_merge([
        'plate_number' => 'BNA-'.fake()->unique()->numerify('####'), 'seated_capacity' => 40, 'fleet_type' => 'public', 'vehicle_class' => 'aircon',
        'operating_start_time' => '05:00', 'operating_end_time' => '21:00',
    ], $extra));
}

it('makes the prefix from the first letter of each word of the company name', function () {
    expect(BodyNumber::prefix('Bachelor'))->toBe('B')
        ->and(BodyNumber::prefix('Mindanao Star'))->toBe('MS')
        ->and(BodyNumber::prefix('Davao Metro Shuttle'))->toBe('DMS')
        ->and(BodyNumber::prefix(''))->toBe('BUS')
        ->and(BodyNumber::next('Mindanao Star', ['MS-0001', 'MS-0007', 'SAMPLE-DMS-04', null]))->toBe('MS-0008');
});

it('numbers each company\'s new buses on its own, and keeps a body number that was typed', function () {
    $bachelor = bnOperator('Bachelor');
    $star = bnOperator('Mindanao Star');

    expect($this->actingAs($bachelor)->getJson('/api/operator/fleets/next-body-number')->assertOk()->json('data.body_no'))->toBe('B-0001');
    expect(bnAddBus($this, $bachelor)->assertOk()->json('data.body_no'))->toBe('B-0001');
    expect(bnAddBus($this, $bachelor)->assertOk()->json('data.body_no'))->toBe('B-0002');
    expect(bnAddBus($this, $star)->assertOk()->json('data.body_no'))->toBe('MS-0001');
    expect(bnAddBus($this, $bachelor, ['body_no' => 'B-0100'])->assertOk()->json('data.body_no'))->toBe('B-0100');
    expect($this->actingAs($bachelor)->getJson('/api/operator/fleets/next-body-number')->json('data.body_no'))->toBe('B-0101');
    expect(Fleet::where('body_no', 'MS-0001')->value('bus_company_name'))->toBe('Mindanao Star');
});
