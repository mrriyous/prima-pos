<x-mail::message>
# Kode verifikasi

Halo {{ $name !== '' ? $name : 'calon pemilik' }},

Gunakan kode berikut untuk menyelesaikan pendaftaran PrimaPOS:

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

Kode ini berlaku 30 menit. Abaikan email ini jika Anda tidak mendaftar.

Terima kasih,<br>
{{ config('app.name') }}
</x-mail::message>
