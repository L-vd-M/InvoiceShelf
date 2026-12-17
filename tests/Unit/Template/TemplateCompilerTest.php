<?php

use App\Services\Template\LayoutSchema;
use App\Services\Template\TemplateCompiler;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\ValidationException;

function layoutWith(array $blocks): array
{
    return array_merge(LayoutSchema::DEFAULT, ['blocks' => $blocks]);
}

test('the default layout compiles to table based blade with the fixed expressions', function () {
    $blade = (new TemplateCompiler)->compile(LayoutSchema::DEFAULT);

    expect($blade)->toContain('<table class="layout">')
        ->and($blade)->toContain('{!! $company_address !!}')
        ->and($blade)->toContain("@include('app.pdf.invoice.partials.table')")
        ->and($blade)->toContain('@page { size: A4;')
        ->and($blade)->not->toContain('display: flex')
        ->and($blade)->not->toContain('display:grid');
});

test('two half blocks share one row, a full block gets its own', function () {
    $blade = (new TemplateCompiler)->compile(LayoutSchema::DEFAULT);

    expect(substr_count($blade, '<table class="layout">'))->toBe(5);
    expect(substr_count($blade, 'class="cell half"'))->toBe(4);
});

test('user text is escaped for html and for blade', function () {
    $evil = "<script>alert(1)</script> {{ 7*7 }} {!! \$x !!} @php system('id') @endphp @if(true) {INVOICE_NUMBER}";
    $blade = (new TemplateCompiler)->compile(layoutWith([
        ['id' => 't', 'type' => 'text', 'text' => $evil],
        ['id' => 'items', 'type' => 'itemsTable'],
    ]));

    expect($blade)->not->toContain('<script>')
        ->and($blade)->toContain('&lt;script&gt;')
        ->and($blade)->toContain('@{{ 7*7 }}')
        ->and($blade)->toContain('@{!! $x !!}')
        ->and($blade)->toContain('@@php')
        ->and($blade)->toContain('@@if(true)')
        ->and($blade)->toContain('{{ $invoice->invoice_number }}');
});

test('rendering the compiled text block shows the text, not the injected code', function () {
    $blade = (new TemplateCompiler)->compile(layoutWith([
        ['id' => 't', 'type' => 'text', 'text' => "{{ 7*7 }} @php echo 'pwned'; @endphp <b>x</b>"],
        ['id' => 'items', 'type' => 'itemsTable'],
    ]));
    $body = substr($blade, strpos($blade, '<body>'), strpos($blade, '@include(\'app.pdf.invoice') - strpos($blade, '<body>'));
    $html = Blade::render($body);

    expect($html)->toContain('{{ 7*7 }}')->and($html)->not->toContain('49')->and($html)->not->toContain('pwned</td>')->and($html)->toContain('&lt;b&gt;x&lt;/b&gt;');
});

test('the schema refuses unknown block types, bad colours, duplicate ids and a missing items table', function () {
    $bad = [
        layoutWith([['id' => 'a', 'type' => 'script'], ['id' => 'i', 'type' => 'itemsTable']]),
        array_merge(LayoutSchema::DEFAULT, ['theme' => array_merge(LayoutSchema::DEFAULT['theme'], ['primary' => 'red;}</style>'])]),
        layoutWith([['id' => 'a', 'type' => 'text'], ['id' => 'a', 'type' => 'itemsTable']]),
        layoutWith([['id' => 'a', 'type' => 'text']]),
        layoutWith([['id' => 'i', 'type' => 'itemsTable'], ['id' => 'j', 'type' => 'itemsTable']]),
    ];

    foreach ($bad as $layout) {
        expect(fn () => LayoutSchema::validate($layout))->toThrow(ValidationException::class);
    }
});

test('unknown keys on a block are dropped', function () {
    $out = LayoutSchema::validate(layoutWith([
        ['id' => 'i', 'type' => 'itemsTable', 'html' => '<b>x</b>', 'onclick' => 'x'],
    ]));

    expect($out['blocks'][0])->toBe(['id' => 'i', 'type' => 'itemsTable']);
});
