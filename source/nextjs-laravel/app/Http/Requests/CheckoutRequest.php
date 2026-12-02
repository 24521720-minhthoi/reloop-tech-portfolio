<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function prepareForValidation(): void
    {
        $address = $this->input('shipping_address', []);
        if (is_array($address)) {
            foreach ($address as $key => $value) if (is_string($value)) $address[$key] = trim($value);
            if (isset($address['phone'])) $address['phone'] = preg_replace('/[\s.()-]/', '', $address['phone']);
            $this->merge(['shipping_address' => $address]);
        }
    }

    public function rules(): array
    {
        return [
            'listing_ids' => 'required|array|min:1|max:20',
            'listing_ids.*' => 'required|uuid|distinct|exists:listings,listing_id',
            'checkout_key' => 'required|uuid',
            'shipping_address' => 'required|array:name,phone,province,ward,address,province_id,ward_id',
            'shipping_address.province_id' => 'nullable|integer|min:1',
            'shipping_address.ward_id' => 'nullable|integer|min:1',
            'shipping_address.name' => 'required|string|min:2|max:120',
            'shipping_address.phone' => ['required', 'regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/'],
            'shipping_address.province' => 'required|string|min:2|max:120',
            'shipping_address.ward' => 'required|string|min:2|max:120',
            'shipping_address.address' => 'required|string|min:5|max:500',
            'contact_email' => 'required|email:rfc|max:255',
            'shipping_method' => ['required', Rule::in(array_merge(array_keys(config('checkout.shipping')),app()->environment(['local','testing'])?['CARRIER']:[]))],
            'shipping_quote_id'=>'required_if:shipping_method,CARRIER|nullable|uuid',
            'payment_method' => ['required', Rule::in(['COD', 'BANKING', 'SANDBOX'])],
            'customer_note' => 'nullable|string|max:1000',
            'reward_code' => 'nullable|string|max:40',
            'use_wallet' => 'sometimes|boolean',
            'expected_total' => 'sometimes|integer|min:0',
            'expected_wallet_applied' => 'sometimes|integer|min:0',
        ];
    }

    public function attributes(): array
    {
        return ['shipping_address.name' => 'họ tên người nhận', 'shipping_address.phone' => 'số điện thoại Việt Nam', 'shipping_address.province' => 'tỉnh / thành phố', 'shipping_address.ward' => 'phường / xã', 'shipping_address.address' => 'số nhà, tên đường', 'contact_email' => 'email nhận thông báo', 'shipping_method' => 'phương thức vận chuyển', 'payment_method' => 'phương thức thanh toán'];
    }
}
