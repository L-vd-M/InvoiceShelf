<?php

use App\Models\Invoice;
use App\Models\PdfTemplate;
use App\Models\User;
use App\Services\Template\LayoutSchema;
use App\Services\Template\TemplateStorageService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    $this->company = User::find(1)->companies()->first();
});

function studioInvoice($company, PdfTemplate $template): Invoice
{
    return Invoice::factory()->create(['company_id' => $company->id, 'template_name' => $template->studioName()]);
}

afterEach(function () {
    PdfTemplate::all()->each(fn ($t) => app(TemplateStorageService::class)->delete($t));
});

test('a saved studio layout renders a real invoice to a pdf through dompdf', function () {
    $template = app(TemplateStorageService::class)->save($this->company->id, 'Clean Blue', LayoutSchema::DEFAULT);

    expect($template->name)->toBe('clean-blue')
        ->and(Storage::disk('pdf_templates')->exists("/invoice/studio-{$this->company->id}-clean-blue.blade.php"))->toBeTrue();

    $invoice = studioInvoice($this->company, $template);
    $pdf = $invoice->getPDFData();

    expect(substr($pdf->output(), 0, 5))->toBe('%PDF-')
        ->and(strlen($pdf->output()))->toBeGreaterThan(5000);
});

test('the compiled template shows the invoice number and the items table', function () {
    $layout = array_merge(LayoutSchema::DEFAULT, ['blocks' => [
        ['id' => 't', 'type' => 'text', 'text' => 'Invoice {INVOICE_NUMBER} for {CUSTOMER_NAME}'],
        ['id' => 'items', 'type' => 'itemsTable'],
    ]]);
    $template = app(TemplateStorageService::class)->save($this->company->id, 'Plain', $layout);
    $invoice = studioInvoice($this->company, $template);

    $html = view('pdf_templates::invoice.'.$template->studioName(), [
        'invoice' => $invoice, 'customFields' => collect(), 'company_address' => '', 'shipping_address' => '',
        'billing_address' => '', 'notes' => '', 'logo' => null, 'logoHeight' => 50, 'taxes' => collect(),
    ])->render();

    expect($html)->toContain('Invoice '.$invoice->invoice_number)->toContain('items-table');
});

test('saving twice bumps the version only when the output changed', function () {
    $svc = app(TemplateStorageService::class);
    $a = $svc->save($this->company->id, 'V', LayoutSchema::DEFAULT);
    $b = $svc->save($this->company->id, 'V', LayoutSchema::DEFAULT);
    $changed = LayoutSchema::DEFAULT;
    $changed['theme']['primary'] = '#112233';
    $c = $svc->save($this->company->id, 'V', $changed);

    expect($a->version)->toBe(1)->and($b->version)->toBe(1)->and($c->version)->toBe(2)
        ->and(PdfTemplate::where('company_id', $this->company->id)->count())->toBe(1);
});

test('an invalid layout is refused and nothing is written', function () {
    $bad = LayoutSchema::DEFAULT;
    $bad['blocks'][] = ['id' => 'x', 'type' => 'script'];

    expect(fn () => app(TemplateStorageService::class)->save($this->company->id, 'Bad', $bad))
        ->toThrow(ValidationException::class);
    expect(PdfTemplate::count())->toBe(0)
        ->and(Storage::disk('pdf_templates')->exists('/invoice/studio-'.$this->company->id.'-bad.blade.php'))->toBeFalse();
});

test('two companies can use the same template name without sharing a file', function () {
    $svc = app(TemplateStorageService::class);
    $a = $svc->save(1, 'Shared', LayoutSchema::DEFAULT);
    $b = $svc->save(2, 'Shared', LayoutSchema::DEFAULT);

    expect($a->studioName())->not->toBe($b->studioName());
    expect(Storage::disk('pdf_templates')->exists('/invoice/'.$a->studioName().'.blade.php'))->toBeTrue()
        ->and(Storage::disk('pdf_templates')->exists('/invoice/'.$b->studioName().'.blade.php'))->toBeTrue();
});
