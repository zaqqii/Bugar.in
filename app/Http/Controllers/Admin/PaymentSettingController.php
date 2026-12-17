<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPaymentSettingService;
use Illuminate\Http\Request;

class PaymentSettingController extends Controller
{
    public function edit(AdminPaymentSettingService $service)
    {
        $accounts = $service->getAccounts();

        return view('admin.payment-settings.edit', [
            'bank1' => $accounts['bank_1'],
            'bank2' => $accounts['bank_2'],
            'qris'  => $accounts['qris'],
        ]);
    }

    public function update(Request $request, AdminPaymentSettingService $service)
    {
        $validated = $request->validate([
            'bank_1_name'    => ['required', 'string', 'max:50'],
            'bank_1_account' => ['required', 'digits_between:8,25'],
            'bank_1_holder'  => ['required', 'string', 'max:100'],
            'bank_2_name'    => ['required', 'string', 'max:50'],
            'bank_2_account' => ['required', 'digits_between:8,25'],
            'bank_2_holder'  => ['required', 'string', 'max:100'],
            'qris_holder'      => ['required', 'string', 'max:100'],
            'qris_merchant_id' => ['nullable', 'digits_between:6,25'],
            'qris_image'       => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'bank_1_name.required'          => 'Nama Bank 1 wajib diisi.',
            'bank_1_account.required'       => 'Nomor VA / Rekening Bank 1 wajib diisi.',
            'bank_1_account.digits_between' => 'Nomor VA / Rekening Bank 1 harus berupa 8–25 digit angka.',
            'bank_1_holder.required'        => 'Nama pemilik rekening Bank 1 wajib diisi.',
            'bank_2_name.required'          => 'Nama Bank 2 wajib diisi.',
            'bank_2_account.required'       => 'Nomor VA / Rekening Bank 2 wajib diisi.',
            'bank_2_account.digits_between' => 'Nomor VA / Rekening Bank 2 harus berupa 8–25 digit angka.',
            'bank_2_holder.required'        => 'Nama pemilik rekening Bank 2 wajib diisi.',
            'qris_holder.required'          => 'Nama merchant QRIS wajib diisi.',
            'qris_merchant_id.digits_between' => 'ID Merchant / NMID QRIS harus berupa 6–25 digit angka.',
            'qris_image.image'              => 'File QRIS harus berupa gambar.',
            'qris_image.mimes'              => 'Format gambar QRIS harus JPG, JPEG, PNG, atau WEBP.',
            'qris_image.max'                => 'Ukuran gambar QRIS maksimal 2 MB.',
        ]);

        $service->saveAccounts($validated, $request->file('qris_image'));

        return redirect()
            ->route('admin.payment-settings.edit')
            ->with('success', 'Pengaturan 2 Bank VA & 1 QRIS verifikasi berhasil disimpan dan langsung aktif untuk Penyedia Komunitas.');
    }
}
