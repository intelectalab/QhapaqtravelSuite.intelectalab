<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

final class DocumentText
{
    public const MAX_CHARS = 60000;

    public const MAX_ROWS = 400;

    private const PAGE_BYTES = 3_000_000;

    public function spreadsheet(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('No pudimos abrir la planilla. Guárdala como .xlsx o .csv e inténtalo de nuevo.');
        }

        $shared = $this->sharedStrings((string) $zip->getFromName('xl/sharedStrings.xml'));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheet === '') {
            throw new RuntimeException('La planilla no tiene hojas con datos.');
        }

        $xml = $this->xml($sheet);
        $lines = [];

        foreach ($xml->sheetData->row ?? [] as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $column = $this->columnIndex((string) $cell['r']);
                $type = (string) $cell['t'];
                $value = match ($type) {
                    's' => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => $this->richText($cell->is),
                    default => (string) $cell->v,
                };
                $cells[$column ?? count($cells)] = $value;
            }

            if (array_filter($cells, fn (string $value): bool => trim($value) !== '') === []) {
                continue;
            }

            $filled = [];
            for ($index = 0, $last = max(array_keys($cells)); $index <= $last; $index++) {
                $filled[] = $this->csvCell($cells[$index] ?? '');
            }

            $lines[] = implode(',', $filled);

            if (count($lines) >= self::MAX_ROWS) {
                break;
            }
        }

        return mb_substr(implode("\n", $lines), 0, self::MAX_CHARS);
    }

    public function page(string $url): string
    {
        $this->assertPublic($url);

        try {
            $response = Http::withOptions(['allow_redirects' => false])->withHeaders(['User-Agent' => 'KipuControl-Importador/1.0'])->connectTimeout(10)->timeout(20)->get($url);
        } catch (ConnectionException) {
            throw new RuntimeException('No pudimos abrir la página. Revisa la dirección e inténtalo de nuevo.');
        }

        if ($response->redirect()) {
            throw new RuntimeException('La página redirige a otra dirección. Pega la dirección final, la que ves en el navegador.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('La página respondió con un error ('.$response->status().'). Revisa la dirección.');
        }

        $html = mb_substr($response->body(), 0, self::PAGE_BYTES);
        $html = (string) preg_replace('#<(script|style|noscript|svg|template)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/tr|/h[1-6]|/section|/article)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = trim((string) preg_replace("/\s*\n\s*/", "\n", $text));

        if ($text === '') {
            throw new RuntimeException('La página no tiene texto que podamos leer.');
        }

        return mb_substr($text, 0, self::MAX_CHARS);
    }

    public function assertPublic(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('La dirección debe empezar con http:// o https://.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('La dirección no puede apuntar a una red interna.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === []) {
            throw new RuntimeException('No pudimos encontrar ese dominio. Revisa la dirección.');
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('La dirección no puede apuntar a una red interna.');
            }
        }
    }

    private function sharedStrings(string $xml): array
    {
        if ($xml === '') {
            return [];
        }

        $strings = [];

        foreach ($this->xml($xml)->si as $item) {
            $strings[] = $this->richText($item);
        }

        return $strings;
    }

    private function richText(?SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function columnIndex(string $reference): ?int
    {
        if (preg_match('/^([A-Z]+)/', $reference, $match) !== 1) {
            return null;
        }

        $index = 0;
        foreach (str_split($match[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function csvCell(string $value): string
    {
        $value = trim(str_replace(["\r", "\n"], ' ', $value));

        return preg_match('/[",]/', $value) === 1 ? '"'.str_replace('"', '""', $value).'"' : $value;
    }

    private function xml(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        if ($xml === false) {
            throw new RuntimeException('No pudimos leer la planilla. Guárdala como .xlsx o .csv e inténtalo de nuevo.');
        }

        return $xml;
    }
}
