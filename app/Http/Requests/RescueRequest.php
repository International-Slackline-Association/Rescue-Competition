<?php

namespace App\Http\Requests;

use App\Enums\RescueRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class RescueRequest extends FormRequest
{
    /**
     * Proof photos: plenty for a phone picture, small enough for shared hosting storage.
     * Keep public/.user.ini (upload_max_filesize) a little above this.
     */
    public const MAX_IMAGE_MB = 8;

    public const IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    public function rules(): array
    {
        return [
            'happened_on' => ['required', 'date', 'before_or_equal:today'],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => [
                $this->route('rescue') ? 'nullable' : 'required',
                File::image()->types(self::IMAGE_TYPES)->max(self::MAX_IMAGE_MB * 1024),
            ],
            'role' => ['required', Rule::enum(RescueRole::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'image.max' => 'The photo must be '.self::MAX_IMAGE_MB.' MB or smaller.',
            'image.mimes' => 'The photo must be a JPG, PNG or WebP image.',
        ];
    }

    public function rescueData(): array
    {
        return $this->safe()->only(['happened_on', 'location', 'description']);
    }

    public function role(): RescueRole
    {
        return RescueRole::from($this->validated('role'));
    }
}
