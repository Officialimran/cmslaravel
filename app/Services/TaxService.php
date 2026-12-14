<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\TaxClass;
use App\Models\TaxRate;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tax classes, tax rates and the tax arithmetic.
 *
 * A rate is found for a product's tax class and the customer's address: a rate for the address's
 * region beats one for its country, which beats a rate for everywhere. Amounts are integers in
 * minor units; percentages are handled in ten-thousandths so nothing goes through floats.
 */
class TaxService
{
    /**
     * Active rates with their class, loaded once per request.
     *
     * @var Collection<int, TaxRate>|null
     */
    private ?Collection $rates = null;

    /**
     * The rate that applies to a tax class at an address, or null when the class is untaxed there.
     *
     * @param  array{country?: string|null, state?: string|null, city?: string|null}  $address
     */
    public function rateFor(?string $taxClass, array $address): ?TaxRate
    {
        if ($taxClass === null || $taxClass === '') {
            return null;
        }

        $country = strtoupper((string) ($address['country'] ?? '')) ?: (string) config('ecommerce.default_country', 'BD');
        $best = null;
        $bestScore = -1;

        foreach ($this->activeRates() as $rate) {
            if ($rate->taxClass?->slug !== $taxClass) {
                continue;
            }

            $score = $rate->specificityFor($country, $address['state'] ?? null, $address['city'] ?? null);

            if ($score !== null && $score > $bestScore) {
                $best = $rate;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Tax on an amount. When the amount already includes tax, this is the tax contained in it.
     */
    public function taxOn(int $amountMinor, string $rate, bool $inclusive): int
    {
        $units = $this->rateUnits($rate);

        if ($amountMinor <= 0 || $units <= 0) {
            return 0;
        }

        $denominator = $inclusive ? 1_000_000 + $units : 1_000_000;

        return intdiv(2 * $amountMinor * $units + $denominator, 2 * $denominator);
    }

    /**
     * Rates per class for the admin pages.
     *
     * @return Collection<int, TaxClass>
     */
    public function classes(): Collection
    {
        return TaxClass::query()->withCount('rates')->with('rates')->orderBy('position')->orderBy('id')->get();
    }

    /**
     * @return array<string, string> slug => name
     */
    public function classOptions(): array
    {
        return TaxClass::query()->orderBy('position')->orderBy('id')->pluck('name', 'slug')->all();
    }

    /**
     * @param  array{name: string, slug: string}  $data
     */
    public function createClass(array $data): TaxClass
    {
        return TaxClass::query()->create([...$data, 'position' => (int) TaxClass::query()->max('position') + 1]);
    }

    /**
     * Rename a class. The slug is kept, because products refer to it.
     *
     * @param  array{name: string}  $data
     */
    public function updateClass(TaxClass $class, array $data): TaxClass
    {
        $class->update(['name' => $data['name']]);

        return $class;
    }

    /**
     * @throws ValidationException when products still use the class.
     */
    public function deleteClass(TaxClass $class): void
    {
        $used = DB::table('products')->where('tax_class', $class->slug)->whereNull('deleted_at')->count();

        if ($used > 0) {
            throw ValidationException::withMessages(['tax_class' => "{$used} ".str('product')->plural($used)." use the {$class->name} class. Move them to another class first."]);
        }

        $class->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveRate(array $data, ?TaxRate $rate = null): TaxRate
    {
        $data['country'] = filled($data['country'] ?? null) ? strtoupper((string) $data['country']) : null;
        $data['region'] = filled($data['country']) && filled($data['region'] ?? null) ? trim((string) $data['region']) : null;

        $rate ??= new TaxRate;
        $rate->fill($data)->save();

        return $rate;
    }

    /**
     * Products per tax class slug (not counting deleted products).
     *
     * @return array<string, int>
     */
    public function productCounts(): array
    {
        return DB::table('products')->whereNull('deleted_at')->whereNotNull('tax_class')
            ->selectRaw('tax_class, COUNT(*) as aggregate')->groupBy('tax_class')
            ->pluck('aggregate', 'tax_class')->map(fn ($count): int => (int) $count)->all();
    }

    /**
     * Tax on orders placed in a period, from the rates recorded on each order line (cancelled,
     * failed and refunded orders are left out).
     *
     * @return array{orders: int, sales: string, items_tax: string, shipping_tax: string, tax_total: string, rates: list<array{label: string, rate: string, orders: int, taxable: string, tax: string}>, days: list<array{date: string, orders: int, tax: string}>}
     */
    public function report(CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = DB::table('orders')
            ->whereBetween('placed_at', [$from, $to])
            ->whereIn('status', OrderStatus::counted());

        $summary = (clone $orders)
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(grand_total), 0) as sales, COALESCE(SUM(tax_total), 0) as tax_total, COALESCE(SUM(shipping_tax), 0) as shipping_tax')
            ->first();

        $rates = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.placed_at', [$from, $to])
            ->whereIn('orders.status', OrderStatus::counted())
            ->where('order_items.tax_amount', '>', 0)
            ->selectRaw("COALESCE(order_items.tax_label, 'Tax') as label, order_items.tax_rate as rate, COUNT(DISTINCT orders.id) as orders")
            ->selectRaw('SUM(order_items.line_total - order_items.coupon_discount - CASE WHEN orders.prices_include_tax THEN order_items.tax_amount ELSE 0 END) as taxable')
            ->selectRaw('SUM(order_items.tax_amount) as tax')
            ->groupBy('label', 'order_items.tax_rate')
            ->orderByDesc('tax')
            ->get();

        $days = (clone $orders)
            ->selectRaw('DATE(placed_at) as date, COUNT(*) as orders, SUM(tax_total) as tax')
            ->groupByRaw('DATE(placed_at)')
            ->orderBy('date')
            ->get();

        $money = fn (mixed $value): string => number_format((float) $value, 2, '.', '');

        return [
            'orders' => (int) $summary->orders,
            'sales' => $money($summary->sales),
            'items_tax' => $money((float) $summary->tax_total - (float) $summary->shipping_tax),
            'shipping_tax' => $money($summary->shipping_tax),
            'tax_total' => $money($summary->tax_total),
            'rates' => $rates->map(fn (object $row): array => [
                'label' => (string) $row->label,
                'rate' => (string) $row->rate,
                'orders' => (int) $row->orders,
                'taxable' => $money($row->taxable),
                'tax' => $money($row->tax),
            ])->all(),
            'days' => $days->map(fn (object $row): array => ['date' => (string) $row->date, 'orders' => (int) $row->orders, 'tax' => $money($row->tax)])->all(),
        ];
    }

    /**
     * Percentage (up to four decimals) as ten-thousandths of a percent: "15" → 150000.
     */
    private function rateUnits(string $rate): int
    {
        return (int) bcmul($rate, '10000', 0);
    }

    /**
     * @return Collection<int, TaxRate>
     */
    private function activeRates(): Collection
    {
        return $this->rates ??= TaxRate::query()->with('taxClass')->where('is_active', true)->orderBy('id')->get();
    }
}
