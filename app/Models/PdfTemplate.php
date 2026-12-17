<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A template-studio layout. The compiled Blade lives on the `pdf_templates` disk under `studioFileName()`;
 * this row is the editable source and its version history anchor.
 */
class PdfTemplate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['layout' => 'array', 'version' => 'integer'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeWhereCompany($query)
    {
        return $query->where('pdf_templates.company_id', request()->header('company'));
    }

    /** Names are per company on a disk shared by all companies, so the company id is part of the file name. */
    public function studioName(): string
    {
        return 'studio-'.$this->company_id.'-'.$this->name;
    }
}
