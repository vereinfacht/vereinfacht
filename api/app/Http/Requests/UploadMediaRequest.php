<?php

namespace App\Http\Requests;

use App\Models\Media;
use Illuminate\Foundation\Http\FormRequest;

class UploadMediaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (!$user) {
            return false;
        }

        return $this->user()?->can('create', Media::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fileRules = ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'];

        // Guard the synchronous preview conversion against huge-dimension images.
        if (str_starts_with((string) $this->file('file')?->getMimeType(), 'image/')) {
            $fileRules[] = 'dimensions:max_width=10000,max_height=10000';
        }

        return [
            'collectionName' => ['required', 'string', 'in:receipts,members'],
            'clubId' => ['sometimes', 'integer'],
            'file' => $fileRules,
        ];
    }
}
