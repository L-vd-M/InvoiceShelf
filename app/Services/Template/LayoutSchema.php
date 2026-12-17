<?php

namespace App\Services\Template;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Layout JSON of the template studio: a fixed vocabulary of blocks plus page and theme settings.
 * Anything outside the vocabulary is refused, so the compiler can never be handed raw markup.
 */
class LayoutSchema
{
    public const VERSION = 1;

    public const BLOCK_TYPES = ['logo', 'company', 'billTo', 'shipTo', 'meta', 'itemsTable', 'notes', 'text', 'divider', 'spacer'];

    public const FONTS = ['NotoSans', 'DejaVuSans'];

    /** Tokens a `text` block may contain; the compiler turns them into Blade expressions. */
    public const TOKENS = [
        '{INVOICE_NUMBER}' => '$invoice->invoice_number',
        '{INVOICE_DATE}' => '$invoice->formattedInvoiceDate',
        '{DUE_DATE}' => '$invoice->formattedDueDate',
        '{CUSTOMER_NAME}' => '$invoice->customer->name',
        '{COMPANY_NAME}' => '$invoice->company->name',
    ];

    public const DEFAULT = [
        'version' => self::VERSION,
        'documentType' => 'invoice',
        'page' => ['size' => 'A4', 'orientation' => 'portrait', 'margin' => ['top' => 12, 'right' => 10, 'bottom' => 12, 'left' => 10]],
        'theme' => ['font' => 'NotoSans', 'fontSize' => 10, 'primary' => '#5851DB', 'text' => '#040405', 'muted' => '#595959'],
        'blocks' => [
            ['id' => 'logo', 'type' => 'logo', 'width' => 'half'],
            ['id' => 'meta', 'type' => 'meta', 'width' => 'half', 'align' => 'right'],
            ['id' => 'company', 'type' => 'company', 'width' => 'full'],
            ['id' => 'billTo', 'type' => 'billTo', 'width' => 'half'],
            ['id' => 'shipTo', 'type' => 'shipTo', 'width' => 'half'],
            ['id' => 'items', 'type' => 'itemsTable', 'width' => 'full'],
            ['id' => 'notes', 'type' => 'notes', 'width' => 'full'],
        ],
    ];

    /**
     * @return array<string, mixed> the normalised layout
     *
     * @throws ValidationException
     */
    public static function validate(array $layout): array
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        $data = Validator::make($layout, [
            'version' => ['required', Rule::in([self::VERSION])],
            'documentType' => ['required', Rule::in(['invoice'])],
            'page.size' => ['required', Rule::in(['A4', 'Letter'])],
            'page.orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'page.margin' => ['required', 'array'],
            'page.margin.*' => ['required', 'integer', 'between:0,60'],
            'theme.font' => ['required', Rule::in(self::FONTS)],
            'theme.fontSize' => ['required', 'integer', 'between:7,14'],
            'theme.primary' => $hex,
            'theme.text' => $hex,
            'theme.muted' => $hex,
            'blocks' => ['required', 'array', 'min:1', 'max:40'],
            'blocks.*.id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,40}$/', 'distinct'],
            'blocks.*.type' => ['required', Rule::in(self::BLOCK_TYPES)],
            'blocks.*.width' => ['sometimes', Rule::in(['full', 'half'])],
            'blocks.*.align' => ['sometimes', Rule::in(['left', 'center', 'right'])],
            'blocks.*.text' => ['sometimes', 'string', 'max:2000'],
            'blocks.*.height' => ['sometimes', 'integer', 'between:1,200'],
            'blocks.*.bold' => ['sometimes', 'boolean'],
            'blocks.*.color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'blocks.*.fontSize' => ['sometimes', 'integer', 'between:7,28'],
        ])->validate();

        $types = collect($data['blocks'])->pluck('type');
        if ($types->filter(fn ($t) => $t === 'itemsTable')->count() !== 1) {
            throw ValidationException::withMessages(['blocks' => ['A layout needs exactly one itemsTable block.']]);
        }

        // Only the keys of the vocabulary survive; anything else the client sent is dropped.
        $data['blocks'] = collect($data['blocks'])->map(fn (array $b) => collect($b)
            ->only(['id', 'type', 'width', 'align', 'text', 'height', 'bold', 'color', 'fontSize'])->all())->all();

        return $data;
    }
}
