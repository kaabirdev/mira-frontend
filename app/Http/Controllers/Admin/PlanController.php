<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\AuditLogger;
use App\Support\Payments\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function index()
    {
        $plans = Plan::query()
            ->withCount(['payments', 'subscriptions'])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return view('admin.billing.plans.index', compact('plans'));
    }

    public function create()
    {
        $plan = new Plan([
            'currency' => strtoupper((string) mira_setting('billing.currency', 'USD')),
            'is_active' => true,
            'show_on_landing' => true,
            'show_on_pricing' => true,
            'sort' => (int) Plan::query()->max('sort') + 1,
            'features' => [],
        ]);

        return view('admin.billing.plans.form', compact('plan'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $attributes = $this->attributes($request, $data);

        $plan = Plan::query()->create($attributes);

        AuditLogger::log('plan.created', 'Created plan "'.$plan->name.'"', $plan, ['slug' => $plan->slug]);

        return redirect()->route('admin.billing.plans.index')->with('status', 'Plan created.');
    }

    public function edit(Plan $plan)
    {
        return view('admin.billing.plans.form', compact('plan'));
    }

    public function update(Request $request, Plan $plan)
    {
        $data = $this->validated($request, $plan);
        $attributes = $this->attributes($request, $data);

        if ($plan->is_default && ! $attributes['is_default']) {
            return back()->withErrors(['is_default' => 'Promote another plan to default before unsetting this one.'])->withInput();
        }

        $plan->update($attributes);

        AuditLogger::log('plan.updated', 'Updated plan "'.$plan->name.'"', $plan, ['slug' => $plan->slug]);

        return redirect()->route('admin.billing.plans.index')->with('status', 'Plan updated.');
    }

    public function destroy(Plan $plan)
    {
        if ($plan->is_default) {
            return back()->with('error', 'The default fallback plan cannot be deleted.');
        }

        if ($plan->payments()->exists() || $plan->subscriptions()->exists()) {
            return back()->with('error', 'This plan has payment or subscription history. Disable it instead of deleting it.');
        }

        $name = $plan->name;
        $plan->delete();

        AuditLogger::log('plan.deleted', 'Deleted plan "'.$name.'"');

        return redirect()->route('admin.billing.plans.index')->with('status', 'Plan deleted.');
    }

    public function toggle(Plan $plan)
    {
        if ($plan->is_default && $plan->is_active) {
            return back()->with('error', 'The default fallback plan must stay active.');
        }

        $plan->update(['is_active' => ! $plan->is_active]);

        AuditLogger::log('plan.toggled', ($plan->is_active ? 'Enabled' : 'Disabled').' plan "'.$plan->name.'"', $plan);

        return back()->with('status', 'Plan updated.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?Plan $plan = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'alpha_dash', 'max:60', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'yearly_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'features' => ['nullable', 'string', 'max:5000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'show_on_landing' => ['nullable', 'boolean'],
            'show_on_pricing' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function attributes(Request $request, array $data): array
    {
        $currency = strtoupper((string) $data['currency']);
        $price = Money::toMinor((float) $data['price'], $currency);
        $yearlyInput = $data['yearly_price'] ?? null;
        $yearly = ($yearlyInput !== null && $yearlyInput !== '')
            ? Money::toMinor((float) $yearlyInput, $currency)
            : null;

        $features = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($data['features'] ?? '')) ?: []),
            fn ($line) => $line !== ''
        ));

        $isDefault = $request->boolean('is_default');

        if ($isDefault && ($price > 0 || ($yearly ?? 0) > 0)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'is_default' => 'The default fallback plan must be free (price 0).',
            ]);
        }

        return [
            'slug' => strtolower((string) $data['slug']),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'currency' => $currency,
            'price' => $price,
            'yearly_price' => $yearly,
            'daily_limit' => (int) $data['daily_limit'],
            'features' => $features,
            'is_active' => $request->boolean('is_active'),
            'is_default' => $isDefault,
            'show_on_landing' => $request->boolean('show_on_landing'),
            'show_on_pricing' => $request->boolean('show_on_pricing'),
            'sort' => (int) ($data['sort'] ?? 0),
        ];
    }
}
