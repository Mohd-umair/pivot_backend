<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AlertRuleRequest;
use App\Http\Resources\AlertRuleResource;
use App\Models\AlertRule;
use App\Models\Role;
use App\Models\User;
use App\Services\Alerts\AlertService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Alert rules (Admin > Settings), route group can:settings.manage.
 * Rules belong to the admin's company; another company's rule answers 404.
 */
final class AlertRuleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $rules = AlertRule::query()->where('company_id', $this->user($request)->company_id)->orderBy('event')->orderBy('id')->get();

        return AlertRuleResource::collection($rules)->additional(['meta' => [
            'events' => array_map(fn (AlertEvent $e): array => [
                'value' => $e->value, 'label' => $e->label(), 'uses_days_before' => $e->usesDaysBefore(),
            ], AlertEvent::cases()),
            'channels' => array_map(fn (AlertChannel $c): array => ['value' => $c->value, 'label' => $c->label()], AlertChannel::cases()),
            'roles' => Role::query()->orderBy('name')->get()->map(fn (Role $r): array => [
                'id' => $r->public_id, 'name' => $r->name, 'colour' => $r->colour, 'is_active' => $r->is_active,
            ])->values(),
        ]]);
    }

    public function store(AlertRuleRequest $request): JsonResponse
    {
        $rule = AlertRule::query()->create([...$request->ruleAttributes(), 'company_id' => $this->user($request)->company_id]);

        return (new AlertRuleResource($rule))->response()->setStatusCode(201);
    }

    public function update(AlertRuleRequest $request, AlertRule $alertRule): AlertRuleResource
    {
        $this->ownCompany($request, $alertRule);
        $alertRule->update($request->ruleAttributes());

        return new AlertRuleResource($alertRule);
    }

    public function destroy(Request $request, AlertRule $alertRule): Response
    {
        $this->ownCompany($request, $alertRule);
        $alertRule->delete();

        return response()->noContent();
    }

    /**
     * Who would receive what if the alerts ran now: names and counts only,
     * no employee data.
     */
    public function preview(Request $request, AlertService $alerts): JsonResponse
    {
        $today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
        $planned = $alerts->plan($today, $this->user($request)->company_id);

        return response()->json(['data' => array_map(fn (array $p): array => [
            'recipient' => ['id' => $p['user']->public_id, 'name' => $p['user']->name, 'email' => $p['user']->email],
            'channel' => $p['channel']->value,
            'channel_label' => $p['channel']->label(),
            'scope' => $p['digest']->scope,
            'counts' => $p['digest']->counts(),
            'total' => $p['digest']->total(),
        ], $planned), 'meta' => ['date' => $today->toDateString()]]);
    }

    private function ownCompany(Request $request, AlertRule $rule): void
    {
        abort_unless((int) $rule->company_id === (int) $this->user($request)->company_id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
