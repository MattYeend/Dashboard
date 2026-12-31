<?php

declare(strict_types=1);

namespace App\Http\Requests\Attachments;

use App\Models\Attachment;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Organisation;
use App\Services\Attachments\AttachableTypeRegistryService;
use App\Services\Contracts\ActiveCheckerService as ContractActiveCheckerService;
use App\Services\Expenses\ActiveCheckerService as ExpenseActiveCheckerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAttachmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Attachment::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'attachable_type' => $this->attachableTypeRules(),
            'attachable_id' => $this->attachableIdRules(),
            'file' => $this->fileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attachable_type.required' => 'The attachable type is required.',
            'attachable_id.required' => 'The attachable ID is required.',
            'file.required' => 'A file is required.',
            'file.mimetypes' => 'That file type is not permitted.',
            'file.max' => 'The file may not be larger than '.(config('attachments.max_size_kb') / 1024).'MB.',
        ];
    }

    /**
     * @return array<mixed>
     */
    protected function attachableTypeRules(): array
    {
        return [
            'required',
            'string',
            Rule::in(array_keys(app(AttachableTypeRegistryService::class)->all())),
        ];
    }

    /**
     * @return array<mixed>
     */
    protected function attachableIdRules(): array
    {
        return [
            'required',
            'integer',
            'min:1',
        ];
    }

    /**
     * MIME type is checked against actual file content by Laravel's
     * 'mimetypes' rule (finfo-backed), not the client-supplied extension.
     *
     * @return array<mixed>
     */
    protected function fileRules(): array
    {
        return [
            'required',
            'file',
            'mimetypes:'.implode(',', array_keys(config('attachments.allowed_mime_types'))),
            'max:'.config('attachments.max_size_kb'),
        ];
    }

    /**
     * Confirm the target record actually exists before we accept the upload.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = $this->input('attachable_type');
                $id = $this->input('attachable_id');

                if (! $type || ! $id) {
                    return;
                }

                $modelClass = app(AttachableTypeRegistryService::class)->modelClassForKey($type);

                if (! $modelClass) {
                    return;
                }

                $attachable = $modelClass::find($id);

                if (! $attachable) {
                    $validator->errors()->add('attachable_id', 'The selected record does not exist.');

                    return;
                }

                // Receipts may only be added by someone who can edit the
                // expense, while it is still a draft or rejected.
                if ($attachable instanceof Expense
                    && (! $this->user()->can('update', $attachable)
                        || ! app(ExpenseActiveCheckerService::class)->isEditable($attachable))) {
                    $validator->errors()->add('file', 'Receipts cannot be added to this expense.');

                    return;
                }

                // Signed copies may only be added by someone who can edit the
                // contract, while it is still a draft or active.
                if ($attachable instanceof Contract
                    && (! $this->user()->can('update', $attachable)
                        || ! app(ContractActiveCheckerService::class)->isEditable($attachable))) {
                    $validator->errors()->add('file', 'Files cannot be added to this contract.');

                    return;
                }

                // Company/Contact/Deal/Order are already scoped to the
                // current tenant by their own organisation-scoped global
                // query behaviour, so the find() above already excludes
                // records outside this organisation. Organisation itself
                // *is* the tenant boundary, not scoped by one, so it needs
                // an explicit membership check here rather than relying on
                // an implicit one that doesn't exist for it.
                if ($attachable instanceof Organisation
                    && ! $attachable->activeUsers()->whereKey($this->user()->id)->exists()) {
                    $validator->errors()->add('attachable_id', 'The selected record does not exist.');
                }
            },
        ];
    }
}
