<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

final class PayrollExcelOpeningView
{
    public function prepare(string $source): ?string
    {
        $copy = tempnam(sys_get_temp_dir(), 'payroll-download-');
        if ($copy === false) {
            throw new RuntimeException('No se pudo preparar la descarga.');
        }

        $zip = new ZipArchive;
        $keepCopy = false;

        try {
            if (! copy($source, $copy) || $zip->open($copy) !== true) {
                throw new RuntimeException('No se pudo abrir el Excel para preparar la descarga.');
            }

            try {
                $changed = $this->resetSheetViews($zip);
            } finally {
                if (! $zip->close()) {
                    throw new RuntimeException('No se pudo finalizar el Excel para la descarga.');
                }
            }

            $keepCopy = $changed;

            return $changed ? $copy : null;
        } finally {
            if (! $keepCopy) {
                unlink($copy);
            }
        }
    }

    private function resetSheetViews(ZipArchive $zip): bool
    {
        $changed = false;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->getNameIndex($index);
            if ($entry === false || ! preg_match('~^xl/worksheets/[^/]+\.xml$~D', $entry)) {
                continue;
            }

            $xml = $zip->getFromIndex($index);
            $document = new DOMDocument;
            if ($xml === false || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('No se pudo leer una hoja del Excel.');
            }

            $xpath = new DOMXPath($document);
            $views = $xpath->query('/*[local-name()="worksheet"]/*[local-name()="sheetViews"]/*[local-name()="sheetView"][@topLeftCell and @topLeftCell != "A1"]');
            if ($views === false || $views->length === 0) {
                continue;
            }
            if (! $zip->addFromString($entry, $this->resetViewportAttributes($xml, $views->length))) {
                throw new RuntimeException('No se pudo actualizar la vista del Excel.');
            }
            $changed = true;
        }

        return $changed;
    }

    private function resetViewportAttributes(string $xml, int $expected): string
    {
        $tags = <<<'REGEX'
~<!--.*?-->(*SKIP)(*F)|<!\[CDATA\[.*?\]\]>(*SKIP)(*F)|<\?.*?\?>(*SKIP)(*F)|<(?:[\w.-]+:)?sheetView(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>~s
REGEX;
        $attributes = <<<'REGEX'
~(\s+[^\s=<>/]+)(\s*=\s*)(["'])(.*?)\3~s
REGEX;
        $changed = 0;
        $updated = preg_replace_callback($tags, function (array $tag) use ($attributes, &$changed): string {
            return preg_replace_callback($attributes, function (array $attribute) use (&$changed): string {
                if (trim($attribute[1]) !== 'topLeftCell' || $attribute[4] === 'A1') {
                    return $attribute[0];
                }

                $changed++;

                return $attribute[1].$attribute[2].$attribute[3].'A1'.$attribute[3];
            }, $tag[0]) ?? $tag[0];
        }, $xml);

        if ($updated === null || $changed !== $expected) {
            throw new RuntimeException('No se pudo ajustar la posición inicial del Excel.');
        }

        return $updated;
    }
}
