<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export Excel (.xlsx) natif : en-tête en gras sur fond coloré, ligne d'en-tête figée,
 * filtres automatiques et largeurs de colonnes adaptées. Écrit en flux (pas de limite mémoire).
 */
class XlsxExport
{
    /**
     * @param  array<string, float>  $columns  libellé => largeur
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, string $sheetName, array $columns, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheetName, $columns, $rows) {
            $options = new Options(properties: new Properties(
                title: $sheetName, application: 'MEDICA FASO', creator: 'MEDICA FASO', lastModifiedBy: 'MEDICA FASO', language: 'fr-FR',
            ));
            $i = 1;
            foreach ($columns as $width) {
                $options->setColumnWidth($width, $i++);
            }

            $writer = new Writer($options);
            $writer->openToFile('php://output');

            $count = count($columns);
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(mb_substr($sheetName, 0, 31));
            $sheet->setSheetView(new SheetView(freezeRow: 2));

            $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('0B6E99');
            $writer->addRow(Row::fromValuesWithStyle(array_keys($columns), $header));

            $n = 0;
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
                $n++;
            }
            if ($n > 0) {
                $sheet->setAutoFilter(new AutoFilter(0, 1, $count - 1, $n + 1));
            }

            $writer->close();
        }, $filename.'-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
