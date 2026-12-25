<?php

namespace App\Http\Requests\Api\V1\Checkout;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shipping_name' => [
                'required',
                'string',
                'max:255',
            ],

            'shipping_email' => [
                'required',
                'email',
                'max:255',
            ],

            'shipping_phone' => [
                'required',
                'string',
                'max:30',
            ],

            'shipping_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'shipping_city' => [
                'required',
                'string',
                'max:100',
            ],

            'shipping_postal_code' => [
                'nullable',
                'string',
                'max:20',
            ],

            'shipping_country' => [
                'required',
                'string',
                'max:100',
            ],
            'payment_method' => [
                'required',
                'string',
                'in:cash_on_delivery,stripe',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'shipping_name.required' => 'Please enter your full name.',
            'shipping_email.required' => 'Please enter your email address.',
            'shipping_email.email' => 'Please enter a valid email address.',
            'shipping_phone.required' => 'Please enter your phone number.',
            'shipping_address.required' => 'Please enter your delivery address.',
            'shipping_city.required' => 'Please enter your city.',
            'shipping_country.required' => 'Please select your country.',
        ];
    }
}
