<?php

namespace App\Services\Template;

use App\Models\PdfTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves a studio layout: validates, compiles, writes the Blade to the `pdf_templates` disk where the existing
 * template picker already looks, and bumps the version only when the compiled output changed.
 */
class TemplateStorageService
{
    public function __construct(private readonly TemplateCompiler $compiler) {}

    public function save(int $companyId, string $name, array $layout): PdfTemplate
    {
        $layout = LayoutSchema::validate($layout);
        $slug = Str::slug($name);
        abort_if($slug === '', 422, 'The template needs a name.');

        $blade = $this->compiler->compile($layout);
        $hash = hash('sha256', $blade);

        return DB::transaction(function () use ($companyId, $slug, $layout, $blade, $hash) {
            $template = PdfTemplate::firstOrNew(['company_id' => $companyId, 'document_type' => $layout['documentType'], 'name' => $slug]);
            $changed = $template->exists && $template->compiled_hash !== $hash;

            $template->layout = $layout;
            $template->compiled_hash = $hash;
            $template->version = $template->exists ? $template->version + ($changed ? 1 : 0) : 1;
            $template->save();

            Storage::disk('pdf_templates')->put(sprintf('/%s/%s.blade.php', $layout['documentType'], $template->studioName()), $blade);

            return $template;
        });
    }

    public function delete(PdfTemplate $template): void
    {
        Storage::disk('pdf_templates')->delete(sprintf('/%s/%s.blade.php', $template->document_type, $template->studioName()));
        $template->delete();
    }
}
