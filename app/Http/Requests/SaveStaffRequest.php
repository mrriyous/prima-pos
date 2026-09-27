<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_TEAM) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = $this->user()?->business_id;
        $staff = $this->route('user');
        $staffId = $staff instanceof User ? $staff->id : null;
        $role = $this->input('role');

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9]+$/',
                Rule::unique('users', 'username')
                    ->ignore($staffId)
                    ->where(fn ($query) => $query->where('business_id', $businessId)->whereNull('deleted_at')),
            ],
            'email' => [
                Rule::requiredIf(fn () => $role !== User::ROLE_CASHIER),
                'nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($staffId),
            ],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]{6,20}$/'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['nullable', Rule::in([User::GENDER_MALE, User::GENDER_FEMALE])],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'post_code' => ['nullable', 'string', 'max:20'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,gif,webp', 'max:2048'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'role' => ['required', Rule::in([User::ROLE_CASHIER, User::ROLE_MANAGER, User::ROLE_ADMIN])],
            'location_ids' => [
                Rule::excludeIf($role === User::ROLE_ADMIN),
                'required', 'array', 'min:1',
                ...($role === User::ROLE_CASHIER ? ['max:1'] : []),
            ],
            'location_ids.*' => [
                'integer', 'distinct',
                Rule::exists('locations', 'id')->where(fn ($query) => $query->where('business_id', $businessId)->where('is_active', true)->whereNull('deleted_at')),
            ],
            'is_active' => ['required', 'boolean'],
            'password' => [$staffId === null ? 'required' : 'nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama lengkap',
            'username' => 'Username',
            'email' => 'Email',
            'phone' => 'Nomor Telepon',
            'date_of_birth' => 'Tanggal Lahir',
            'gender' => 'Jenis Kelamin',
            'address' => 'Alamat',
            'city' => 'Kota',
            'post_code' => 'Kode Pos',
            'avatar' => 'Foto Profil',
            'role' => 'Peran',
            'location_ids' => 'Lokasi',
            'location_ids.*' => 'Lokasi',
            'is_active' => 'Status Akun',
            'password' => 'Kata Sandi',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf dan angka, tanpa spasi atau simbol.',
            'username.unique' => 'Username sudah digunakan oleh staf lain.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka.',
            'date_of_birth.before' => 'Tanggal lahir harus sebelum hari ini.',
            'location_ids.required' => 'Pilih lokasi tempat staf bertugas.',
            'location_ids.min' => 'Pilih lokasi tempat staf bertugas.',
            'location_ids.max' => 'Kasir hanya dapat ditempatkan di satu lokasi.',
            'location_ids.*.exists' => 'Lokasi yang dipilih tidak aktif atau tidak ditemukan.',
            'avatar.max' => 'Ukuran foto profil maksimal 2 MB.',
            'password.min' => 'Kata sandi harus terdiri dari minimal :min karakter.',
            'password.confirmed' => 'Ulangi kata sandi harus sama dengan kata sandi.',
        ];
    }

    /**
     * @return array{
     *     name: string, username: string, email: string|null, phone: string|null, date_of_birth: string|null,
     *     gender: string|null, address: string|null, city: string|null, post_code: string|null,
     *     avatar: UploadedFile|null, remove_avatar: bool, role: string, location_ids: list<int>,
     *     is_active: bool, password: string|null
     * }
     */
    public function staffData(): array
    {
        $avatar = $this->file('avatar');

        return [
            'name' => trim((string) $this->validated('name')),
            'username' => (string) $this->validated('username'),
            'email' => $this->validated('email'),
            'phone' => $this->validated('phone'),
            'date_of_birth' => $this->validated('date_of_birth'),
            'gender' => $this->validated('gender'),
            'address' => $this->validated('address'),
            'city' => $this->validated('city'),
            'post_code' => $this->validated('post_code'),
            'avatar' => $avatar instanceof UploadedFile ? $avatar : null,
            'remove_avatar' => $this->boolean('remove_avatar'),
            'role' => (string) $this->validated('role'),
            'location_ids' => array_values(array_map('intval', (array) $this->validated('location_ids', []))),
            'is_active' => $this->boolean('is_active'),
            'password' => $this->validated('password'),
        ];
    }
}
