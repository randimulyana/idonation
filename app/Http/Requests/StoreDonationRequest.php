<?php

namespace App\Http\Requests;

use App\Models\Donation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDonationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'donor_name' => ['required', 'string', 'max:100'],
            'donor_email' => ['required', 'string', 'email', 'max:150'],
            'donation_type' => ['required', 'string', Rule::in(array_keys(Donation::TYPES))],
            'amount' => ['required', 'integer', 'min:1000', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom attribute names for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'donor_name' => 'nama donatur',
            'donor_email' => 'email donatur',
            'donation_type' => 'jenis donasi',
            'amount' => 'jumlah donasi',
            'note' => 'catatan',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'donor_name.required' => 'Nama donatur wajib diisi.',
            'donor_email.required' => 'Email donatur wajib diisi.',
            'donor_email.email' => 'Format email tidak valid.',
            'donation_type.required' => 'Jenis donasi wajib dipilih.',
            'donation_type.in' => 'Jenis donasi tidak dikenali.',
            'amount.required' => 'Jumlah donasi wajib diisi.',
            'amount.integer' => 'Jumlah donasi harus berupa angka bulat.',
            'amount.min' => 'Jumlah donasi minimal Rp 1.000.',
            'amount.max' => 'Jumlah donasi terlalu besar.',
            'note.max' => 'Catatan maksimal 255 karakter.',
        ];
    }
}
