<?php

namespace App\Domain\Master\Http\Requests;

use App\Domain\Master\Models\Item;
use App\Support\Tenancy\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->isMethod('POST') ? 'master.item.create' : 'master.item.update');
    }

    public function rules(): array
    {
        $id = $this->route('id') ? (int) $this->route('id') : null;
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];
        $disc = ['nullable', 'numeric', 'between:0,100'];

        return [
            'code' => ['required', 'string', 'max:50', TenantRule::unique('items', 'code', $id)],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(Item::TYPES)],
            'category_id' => ['nullable', TenantRule::exists('item_categories')],
            'brand_id' => ['nullable', TenantRule::exists('brands')],
            'base_unit_id' => ['required', TenantRule::exists('units')],
            'cost_price' => $money,
            'sell_status' => ['required', Rule::in(['active', 'inactive'])],
            'price_mode' => ['required', Rule::in(['single', 'unit', 'qty_tier', 'level'])],
            'disc1' => $disc,
            'disc2' => $disc,
            'disc3' => $disc,
            'min_stock' => $money,
            'track_serial' => ['nullable', 'boolean'],

            'units' => ['required', 'array', 'min:1', 'max:20'],
            'units.*.unit_id' => ['required', TenantRule::exists('units')],
            'units.*.conversion' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'units.*.barcode' => ['nullable', 'string', 'max:100'],
            'units.*.cost_price' => $money,
            'units.*.sell_price' => $money,

            'tiers' => ['nullable', 'array', 'max:200'],
            'tiers.*.unit_id' => ['required', TenantRule::exists('units')],
            'tiers.*.up_to_qty' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999'],
            'tiers.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],

            'level_prices' => ['nullable', 'array', 'max:200'],
            'level_prices.*.unit_id' => ['required', TenantRule::exists('units')],
            'level_prices.*.level' => ['required', 'integer', 'between:1,99'],
            'level_prices.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],

            'components' => ['nullable', 'array', 'max:100'],
            'components.*.component_item_id' => ['required', TenantRule::exists('items')],
            'components.*.unit_id' => ['required', TenantRule::exists('units')],
            'components.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ];
    }
}