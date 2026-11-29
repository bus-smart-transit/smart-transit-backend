<?php

namespace App\Http\Requests;

use App\Services\LegPlanningService;
use App\Support\ServiceType;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 4 (2026-11-19): the input rules of `RouteDurationFactorController::planLegs`, moved out of the controller unchanged.
 */
class RouteDurationFactorPlanLegsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 2026-11-21 (user): the route alone is enough (the route is chosen when scheduling).
            'fleet_route_id' => 'required_without:route_id|nullable|integer|exists:fleets_routes,fleet_route_id',
            'route_id' => 'required_without:fleet_route_id|nullable|integer|exists:routes,route_id',
            'scheduled_date' => 'required|date_format:Y-m-d',
            'first_departure_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'service_type' => 'nullable|string|in:'.implode(',', ServiceType::ALL),
            // 2026-10-27 (§4.2): without leg_count the planner decides how many legs fit from the route's travel time.
            'leg_count' => 'nullable|integer|min:1|max:'.LegPlanningService::maxLegs(),
            // 2026-11-29 (user): plan from this leg (1 = the first); its time is first_departure_time.
            'start_leg' => 'nullable|integer|min:1|max:'.LegPlanningService::maxLegs(),
        ];
    }
}
