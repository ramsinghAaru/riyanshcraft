<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\Order;
use App\Models\User;
use App\Models\VendorOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CrmController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $query = $this->scopedLeadQuery($scope, $vendorProfileId)
            ->with(['assignee:id,name', 'customerUser:id,name,email,phone', 'activities.user:id,name']);

        if ($stage = $request->query('stage')) {
            $query->where('stage', $stage);
        }

        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }

        if ($source = $request->query('source')) {
            $query->where('source', $source);
        }

        if ($request->query('followup') === 'due') {
            $query->whereNotIn('stage', ['won', 'lost'])
                ->whereNotNull('next_followup_at')
                ->where('next_followup_at', '<=', Carbon::now('Asia/Kolkata')->endOfDay());
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('contact_name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('lead_code', 'like', "%{$search}%");
            });
        }

        $leads = $query->latest()->get();

        $allScoped = $this->scopedLeadQuery($scope, $vendorProfileId);
        $now = Carbon::now('Asia/Kolkata');
        $totalCount = (clone $allScoped)->count();
        $wonCount = (clone $allScoped)->where('stage', 'won')->count();

        $summary = [
            'total_leads' => $totalCount,
            'open_pipeline_value' => round((float) (clone $allScoped)->whereNotIn('stage', ['won', 'lost'])->sum('estimated_value'), 2),
            'won_value' => round((float) (clone $allScoped)->where('stage', 'won')->sum('estimated_value'), 2),
            'won_count' => $wonCount,
            'conversion_rate' => $totalCount > 0 ? round(($wonCount / $totalCount) * 100, 1) : 0.0,
            'high_priority_count' => (clone $allScoped)->where('priority', 'high')->whereNotIn('stage', ['won', 'lost'])->count(),
            'due_followups' => (clone $allScoped)
                ->whereNotIn('stage', ['won', 'lost'])
                ->whereNotNull('next_followup_at')
                ->where('next_followup_at', '<=', $now->copy()->endOfDay())
                ->count(),
            'stage_counts' => collect(CrmLead::STAGES)->mapWithKeys(function ($st) use ($scope, $vendorProfileId) {
                return [$st => $this->scopedLeadQuery($scope, $vendorProfileId)->where('stage', $st)->count()];
            }),
        ];

        return response()->json([
            'scope' => $scope,
            'summary' => $summary,
            'leads' => $leads,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $validated = $request->validate([
            'contact_name' => ['required', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'city' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:50'],
            'stage' => ['nullable', 'in:' . implode(',', CrmLead::STAGES)],
            'priority' => ['nullable', 'in:low,medium,high'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
            'next_followup_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'customer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'tags' => ['nullable', 'array'],
        ]);

        $now = Carbon::now('Asia/Kolkata');

        $lead = CrmLead::create([
            ...$validated,
            'lead_code' => 'CRM-' . ($scope === 'admin' ? 'ADM' : 'VND') . '-' . $now->format('ymd') . '-' . Str::upper(Str::random(4)),
            'owner_scope' => $scope,
            'vendor_profile_id' => $vendorProfileId,
            'assigned_to' => $request->user()->id,
            'source' => $validated['source'] ?? 'website',
            'stage' => $validated['stage'] ?? 'new',
            'priority' => $validated['priority'] ?? 'medium',
            'estimated_value' => $validated['estimated_value'] ?? 0,
        ]);

        CrmActivity::create([
            'crm_lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'activity_type' => 'note',
            'summary' => 'Lead created in CRM',
            'outcome' => $validated['notes'] ?? "Initial stage: {$lead->stage}",
            'completed_at' => $now,
        ]);

        ActivityLog::record($request->user()->id, 'crm.lead_created', $lead, "Created CRM lead {$lead->lead_code} ({$lead->contact_name})");

        return response()->json([
            'message' => 'CRM lead created.',
            'lead' => $lead->load('activities.user:id,name', 'assignee:id,name'),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $lead = $this->scopedLeadQuery($scope, $vendorProfileId)
            ->with(['activities.user:id,name', 'assignee:id,name', 'customerUser:id,name,email,phone,city,state'])
            ->where('id', $id)
            ->firstOrFail();

        $customerStats = null;
        if ($lead->customer_user_id) {
            if ($scope === 'admin') {
                $customerStats = [
                    'orders_count' => Order::where('user_id', $lead->customer_user_id)->count(),
                    'total_spent' => round((float) Order::where('user_id', $lead->customer_user_id)->sum('grand_total'), 2),
                ];
            } else {
                $customerStats = [
                    'orders_count' => VendorOrder::where('vendor_profile_id', $vendorProfileId)
                        ->whereHas('order', fn ($q) => $q->where('user_id', $lead->customer_user_id))
                        ->count(),
                    'total_spent' => round((float) VendorOrder::where('vendor_profile_id', $vendorProfileId)
                        ->whereHas('order', fn ($q) => $q->where('user_id', $lead->customer_user_id))
                        ->sum('grand_total'), 2),
                ];
            }
        }

        return response()->json([
            'lead' => $lead,
            'customer_stats' => $customerStats,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $lead = $this->scopedLeadQuery($scope, $vendorProfileId)->where('id', $id)->firstOrFail();
        $oldStage = $lead->stage;

        $validated = $request->validate([
            'contact_name' => ['sometimes', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'city' => ['nullable', 'string', 'max:100'],
            'source' => ['sometimes', 'string', 'max:50'],
            'stage' => ['sometimes', 'in:' . implode(',', CrmLead::STAGES)],
            'priority' => ['sometimes', 'in:low,medium,high'],
            'estimated_value' => ['sometimes', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
            'next_followup_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array'],
        ]);

        $lead->update($validated);

        if (isset($validated['stage']) && $validated['stage'] !== $oldStage) {
            CrmActivity::create([
                'crm_lead_id' => $lead->id,
                'user_id' => $request->user()->id,
                'activity_type' => 'stage_change',
                'summary' => "Stage moved from {$oldStage} to {$validated['stage']}",
                'completed_at' => Carbon::now('Asia/Kolkata'),
            ]);
        }

        return response()->json([
            'message' => 'CRM lead updated.',
            'lead' => $lead->fresh(['activities.user:id,name', 'assignee:id,name']),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $lead = $this->scopedLeadQuery($scope, $vendorProfileId)->where('id', $id)->firstOrFail();
        $lead->delete();

        return response()->json(['message' => 'Lead removed from CRM.']);
    }

    public function addActivity(Request $request, int $id): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);

        $lead = $this->scopedLeadQuery($scope, $vendorProfileId)->where('id', $id)->firstOrFail();

        $validated = $request->validate([
            'activity_type' => ['required', 'in:call,email,whatsapp,meeting,note,follow_up'],
            'summary' => ['required', 'string', 'max:255'],
            'outcome' => ['nullable', 'string', 'max:1500'],
            'next_followup_at' => ['nullable', 'date'],
        ]);

        $now = Carbon::now('Asia/Kolkata');

        $activity = CrmActivity::create([
            'crm_lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'activity_type' => $validated['activity_type'],
            'summary' => $validated['summary'],
            'outcome' => $validated['outcome'] ?? null,
            'completed_at' => $now,
        ]);

        $leadUpdates = ['last_contacted_at' => $now];
        if (! empty($validated['next_followup_at'])) {
            $leadUpdates['next_followup_at'] = $validated['next_followup_at'];
        }
        $lead->update($leadUpdates);

        return response()->json([
            'message' => 'Interaction logged.',
            'activity' => $activity->load('user:id,name'),
            'lead' => $lead->fresh(['activities.user:id,name', 'assignee:id,name']),
        ], 201);
    }

    public function syncCustomers(Request $request): JsonResponse
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);
        $now = Carbon::now('Asia/Kolkata');

        if ($scope === 'admin') {
            $users = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'vendor']))->get();
        } else {
            $customerIds = VendorOrder::where('vendor_profile_id', $vendorProfileId)
                ->join('orders', 'vendor_orders.order_id', '=', 'orders.id')
                ->distinct()
                ->pluck('orders.user_id');
            $users = User::whereIn('id', $customerIds)->get();
        }

        $imported = 0;
        foreach ($users as $u) {
            $exists = $this->scopedLeadQuery($scope, $vendorProfileId)
                ->where(function (Builder $q) use ($u) {
                    $q->where('customer_user_id', $u->id);
                    if ($u->email) {
                        $q->orWhere('email', $u->email);
                    }
                })
                ->exists();

            if ($exists) {
                continue;
            }

            $spent = $scope === 'admin'
                ? (float) Order::where('user_id', $u->id)->sum('grand_total')
                : (float) VendorOrder::where('vendor_profile_id', $vendorProfileId)
                    ->whereHas('order', fn ($q) => $q->where('user_id', $u->id))
                    ->sum('grand_total');

            CrmLead::create([
                'lead_code' => 'CRM-' . ($scope === 'admin' ? 'ADM' : 'VND') . '-' . $now->format('ymd') . '-' . Str::upper(Str::random(4)),
                'owner_scope' => $scope,
                'vendor_profile_id' => $vendorProfileId,
                'assigned_to' => $request->user()->id,
                'customer_user_id' => $u->id,
                'contact_name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'city' => $u->city,
                'source' => 'marketplace_customer',
                'stage' => $spent > 0 ? 'won' : 'new',
                'priority' => $spent >= 2000 ? 'high' : 'medium',
                'estimated_value' => $spent,
                'notes' => 'Synced from RIYANSH LIVING customer directory.',
            ]);
            $imported++;
        }

        return response()->json([
            'message' => "Synced {$imported} new contact(s) into CRM.",
            'imported' => $imported,
        ]);
    }

    public function exportCsv(Request $request)
    {
        [$scope, $vendorProfileId] = $this->resolveScope($request);
        $leads = $this->scopedLeadQuery($scope, $vendorProfileId)->latest()->get();

        $lines = ["Lead Code,Contact Name,Company,Phone,Email,City,Source,Stage,Priority,Estimated Value (INR),Next Followup"];
        foreach ($leads as $l) {
            $esc = fn ($v) => '"' . str_replace('"', '""', (string) ($v ?? '')) . '"';
            $lines[] = implode(',', [
                $esc($l->lead_code),
                $esc($l->contact_name),
                $esc($l->company_name),
                $esc($l->phone),
                $esc($l->email),
                $esc($l->city),
                $esc($l->source),
                $esc($l->stage),
                $esc($l->priority),
                $esc($l->estimated_value),
                $esc($l->next_followup_at?->timezone('Asia/Kolkata')->format('Y-m-d H:i')),
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="riyansh-crm-leads.csv"',
        ]);
    }

    protected function resolveScope(Request $request): array
    {
        if ($request->is('api/v1/admin/*')) {
            return ['admin', null];
        }

        $vendor = $request->user()->vendorProfile()->firstOrFail();

        return ['vendor', $vendor->id];
    }

    protected function scopedLeadQuery(string $scope, ?int $vendorProfileId): Builder
    {
        $query = CrmLead::query()->where('owner_scope', $scope);
        if ($scope === 'vendor') {
            $query->where('vendor_profile_id', $vendorProfileId);
        } else {
            $query->whereNull('vendor_profile_id');
        }

        return $query;
    }
}
