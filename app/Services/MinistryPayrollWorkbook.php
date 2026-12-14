<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Generator;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

final class MinistryPayrollWorkbook
{
    public const SHEET = 'FORMATO-MINISTERIO DE TRABAJO M';

    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @param Generator<int, list<float|string|null>> $rows */
    public function download(string $filename, Generator $rows): BinaryFileResponse
    {
        $template = new ZipArchive;
        if ($template->open(resource_path('excel/formatos.xlsx'), ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('No se pudo abrir formatos.xlsx para el informe del Ministerio de Trabajo.');
        }

        try {
            $parts = $this->packageParts($this->fillSheet($template, $rows));
            foreach (['xl/styles.xml', 'xl/theme/theme1.xml'] as $part) {
                $parts[$part] = $this->readPart($template, $part);
            }
        } finally {
            $template->close();
        }

        $path = tempnam(sys_get_temp_dir(), 'planilla-ministerio-');
        if ($path === false) {
            throw new RuntimeException('No se pudo crear el Excel del Ministerio de Trabajo.');
        }

        $output = new ZipArchive;
        try {
            if ($output->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo abrir el archivo de exportación.');
            }
            try {
                foreach ($parts as $name => $contents) {
                    if (! $output->addFromString($name, $contents)) {
                        throw new RuntimeException('No se pudo escribir el Excel del Ministerio de Trabajo.');
                    }
                }
            } finally {
                $closed = $output->close();
            }
            if (! $closed) {
                throw new RuntimeException('No se pudo finalizar el Excel del Ministerio de Trabajo.');
            }
        } catch (Throwable $exception) {
            unlink($path);
            throw $exception;
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    private function fillSheet(ZipArchive $template, Generator $rows): string
    {
        $workbook = $this->xml($template, 'xl/workbook.xml');
        $relations = $this->xml($template, 'xl/_rels/workbook.xml.rels');
        $xpath = new DOMXPath($workbook);
        $xpath->registerNamespace('s', self::SHEET_NS);
        $source = $xpath->query('//s:sheets/s:sheet[@name="'.self::SHEET.'"]')->item(0);
        if (! $source instanceof DOMElement) {
            throw new RuntimeException('La hoja del Ministerio de Trabajo no está en formatos.xlsx.');
        }

        $relationshipId = $source->getAttributeNS(self::REL_NS, 'id');
        $target = '';
        foreach ($relations->getElementsByTagName('Relationship') as $relationship) {
            if ($relationship->getAttribute('Id') === $relationshipId) {
                $target = $relationship->getAttribute('Target');
                break;
            }
        }
        if (! preg_match('~^(?:/xl/)?worksheets/[^/]+\.xml$~D', $target)) {
            throw new RuntimeException('La referencia a la hoja del Ministerio de Trabajo no es válida.');
        }
        $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        $sheet = $this->xml($template, $sheetPath);
        $strings = $this->xml($template, 'xl/sharedStrings.xml')->getElementsByTagNameNS(self::SHEET_NS, 'si');
        $data = $sheet->getElementsByTagNameNS(self::SHEET_NS, 'sheetData')->item(0);
        $header = $data?->firstElementChild;
        if (! $header || $data->childElementCount !== 1) {
            throw new RuntimeException('La hoja de formato debe contener solo el encabezado.');
        }

        $labels = [];
        $columns = [];
        foreach ($header->getElementsByTagNameNS(self::SHEET_NS, 'c') as $cell) {
            $columns[] = substr($cell->getAttribute('r'), 0, -1);
            $value = $strings->item((int) $cell->textContent);
            if ($cell->getAttribute('t') !== 's' || $value === null) {
                throw new RuntimeException('El encabezado de la plantilla contiene una celda no reconocida.');
            }
            $label = $value->textContent;
            $labels[] = $label;
            while ($cell->firstChild !== null) {
                $cell->removeChild($cell->firstChild);
            }
            $cell->setAttribute('t', 'inlineStr');
            $inline = $sheet->createElementNS(self::SHEET_NS, 'is');
            foreach ($value->childNodes as $child) {
                $inline->appendChild($sheet->importNode($child, true));
            }
            $cell->appendChild($inline);
        }
        if ($labels !== $rows->current()) {
            throw new RuntimeException('Las columnas del formato no coinciden con las del informe del Ministerio de Trabajo.');
        }

        $number = 1;
        for ($rows->next(); $rows->valid(); $rows->next()) {
            $number++;
            $row = $sheet->createElementNS(self::SHEET_NS, 'row');
            $row->setAttribute('r', (string) $number);
            foreach ($rows->current() as $index => $value) {
                if ($value === null) {
                    continue;
                }
                $cell = $sheet->createElementNS(self::SHEET_NS, 'c');
                $cell->setAttribute('r', $columns[$index].$number);
                if (is_string($value)) {
                    $cell->setAttribute('t', 'inlineStr');
                    $text = $sheet->createElementNS(self::SHEET_NS, 't');
                    $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                    $text->appendChild($sheet->createTextNode($value));
                    $cell->appendChild($sheet->createElementNS(self::SHEET_NS, 'is'))->appendChild($text);
                } else {
                    $cell->appendChild($sheet->createElementNS(self::SHEET_NS, 'v', (string) $value));
                }
                $row->appendChild($cell);
            }
            $data->appendChild($row);
        }

        $sheet->getElementsByTagNameNS(self::SHEET_NS, 'dimension')->item(0)->setAttribute('ref', 'A1:'.end($columns).$number);
        foreach ($sheet->getElementsByTagNameNS(self::SHEET_NS, 'selection') as $selection) {
            $selection->setAttribute('activeCell', 'A1');
            $selection->setAttribute('sqref', 'A1');
        }

        return $sheet->saveXML();
    }

    private function xml(ZipArchive $archive, string $name): DOMDocument
    {
        $document = new DOMDocument;
        if (! $document->loadXML($this->readPart($archive, $name), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('El formato del Excel contiene XML inválido.');
        }

        return $document;
    }

    private function readPart(ZipArchive $archive, string $name): string
    {
        $contents = $archive->getFromName($name);
        if ($contents === false) {
            throw new RuntimeException("Falta {$name} en el formato del Excel.");
        }

        return $contents;
    }

    /** @return array<string, string> */
    private function packageParts(string $sheet): array
    {
        return [
            '[Content_Types].xml' => <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                    <Default Extension="xml" ContentType="application/xml"/>
                    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                    <Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>
                </Types>
                XML,
            '_rels/.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML,
            'xl/workbook.xml' => sprintf(
                '<workbook xmlns="%s" xmlns:r="%s"><bookViews><workbookView/></bookViews><sheets><sheet name="%s" sheetId="1" r:id="rId1"/></sheets></workbook>',
                self::SHEET_NS,
                self::REL_NS,
                self::SHEET,
            ),
            'xl/_rels/workbook.xml.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
                    <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>
                </Relationships>
                XML,
            'xl/worksheets/sheet1.xml' => $sheet,
        ];
    }
}
