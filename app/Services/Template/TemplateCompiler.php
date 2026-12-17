<?php

namespace App\Services\Template;

/**
 * Compiles a validated layout (see LayoutSchema) into a dompdf-safe Blade template: tables and floats only,
 * no flex or grid. All user text is HTML-escaped and Blade-escaped; the only expressions in the output are the
 * fixed ones written by this class.
 */
class TemplateCompiler
{
    public function compile(array $layout): string
    {
        $layout = LayoutSchema::validate($layout);
        $t = $layout['theme'];
        $m = $layout['page']['margin'];
        $page = $layout['page']['size'].($layout['page']['orientation'] === 'landscape' ? ' landscape' : '');
        $font = $t['font'] === 'DejaVuSans' ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', sans-serif";

        $css = <<<CSS
        @page { size: {$page}; margin: {$m['top']}mm {$m['right']}mm {$m['bottom']}mm {$m['left']}mm; }
        body { font-family: {$font}; font-size: {$t['fontSize']}px; color: {$t['text']}; }
        .muted { color: {$t['muted']}; }
        .primary { color: {$t['primary']}; }
        table.layout { width: 100%; border-collapse: collapse; }
        td.cell { vertical-align: top; padding: 0 0 8px 0; }
        td.half { width: 50%; }
        .attribute-label { color: {$t['muted']}; padding-right: 20px; text-align: left; }
        .attribute-value { text-align: right; }
        CSS;

        $out = "<!DOCTYPE html>\n<html>\n<head>\n<meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\" />\n"
            ."<title>{{ \$invoice->invoice_number }}</title>\n@include(\"app.pdf.partials.fonts\")\n<style type=\"text/css\">\n"
            .$css."\n@include('app.pdf.studio.partials.table-styles')\n</style>\n</head>\n<body>\n";

        foreach ($this->rows($layout['blocks']) as $row) {
            $out .= "<table class=\"layout\"><tr>\n";
            foreach ($row as $block) {
                $class = count($row) === 2 ? 'cell half' : 'cell';
                $out .= "<td class=\"{$class}\"".$this->cellStyle($block).'>'.$this->block($block)."</td>\n";
            }
            $out .= "</tr></table>\n";
        }

        return $out."</body>\n</html>\n";
    }

    /** Pair two consecutive half-width blocks into one row; everything else is a row of its own. */
    private function rows(array $blocks): array
    {
        $rows = [];
        for ($i = 0; $i < count($blocks); $i++) {
            $isHalf = fn (array $b) => ($b['width'] ?? 'full') === 'half';
            if ($isHalf($blocks[$i]) && isset($blocks[$i + 1]) && $isHalf($blocks[$i + 1])) {
                $rows[] = [$blocks[$i], $blocks[$i + 1]];
                $i++;
            } else {
                $rows[] = [$blocks[$i]];
            }
        }

        return $rows;
    }

    private function cellStyle(array $b): string
    {
        $style = [];
        if (isset($b['align'])) {
            $style[] = 'text-align:'.$b['align'];
        }
        if (isset($b['color'])) {
            $style[] = 'color:'.$b['color'];
        }
        if (isset($b['fontSize'])) {
            $style[] = 'font-size:'.$b['fontSize'].'px';
        }
        if (! empty($b['bold'])) {
            $style[] = 'font-weight:bold';
        }

        return $style ? ' style="'.implode(';', $style).'"' : '';
    }

    private function block(array $b): string
    {
        return match ($b['type']) {
            'logo' => '@if ($logo)<img style="height:{{ $logoHeight ?? 50 }}px" src="{{ \App\Support\Pdf\ImageUtils::toBase64Src($logo) }}" alt="">@else<h2>{{ $invoice->customer->company->name ?? \'\' }}</h2>@endif',
            'company' => '{!! $company_address !!}',
            'billTo' => '@if ($billing_address){!! $billing_address !!}@endif',
            'shipTo' => '@if ($shipping_address){!! $shipping_address !!}@endif',
            'meta' => '<table><tr><td class="attribute-label">@lang(\'pdf_invoice_number\')</td><td class="attribute-value">{{ $invoice->invoice_number }}</td></tr>'
                .'<tr><td class="attribute-label">@lang(\'pdf_invoice_date\')</td><td class="attribute-value">{{ $invoice->formattedInvoiceDate }}</td></tr>'
                .'<tr><td class="attribute-label">@lang(\'pdf_invoice_due_date\')</td><td class="attribute-value">{{ $invoice->formattedDueDate }}</td></tr></table>',
            'itemsTable' => "@include('app.pdf.invoice.partials.table')",
            'notes' => '@if ($notes){!! $notes !!}@endif',
            'text' => $this->text($b['text'] ?? ''),
            'divider' => '<hr style="border:0;border-top:1px solid #E8E8E8;margin:0" />',
            'spacer' => '<div style="height:'.(int) ($b['height'] ?? 10).'px"></div>',
        };
    }

    /** Escape user text for HTML and for Blade, then turn the whitelisted tokens into expressions. */
    private function text(string $text): string
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safe = str_replace('@', '@@', $safe);
        $safe = str_replace(['{{', '{!!'], ['@{{', '@{!!'], $safe);

        foreach (LayoutSchema::TOKENS as $token => $expression) {
            $safe = str_replace($token, '{{ '.$expression.' }}', $safe);
        }

        return nl2br($safe, false);
    }
}
