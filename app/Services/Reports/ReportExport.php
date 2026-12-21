<?php

namespace App\Services\Reports;

use App\Support\SimplePdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Turns a BusinessReports dataset into an Excel (.xlsx) or PDF download. */
class ReportExport
{
    /**
     * @param  array{title: string, subtitle: string, columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals?: array<string, mixed>|null}  $data
     */
    public function download(array $data, string $format, string $basename): StreamedResponse|HttpResponse
    {
        $format = $format === 'pdf' ? 'pdf' : 'xlsx';
        $filename = $basename.'-'.now()->format('Y-m-d').'.'.$format;
        $columns = $data['columns'];
        $totals = $this->totalsRow($data);

        if ($format === 'pdf') {
            $pdf = SimplePdf::table(
                $data['title'],
                'SOMFIX · '.$data['subtitle'].' · Generated '.now()->format('Y-m-d H:i'),
                array_column($columns, 'label'),
                array_map(fn (array $row) => array_map(fn (array $c) => $this->text($c, $row[$c['key']] ?? null), $columns), $data['rows']),
                array_map(fn (array $c) => in_array($c['type'], ['money', 'number'], true), $columns),
                $totals ? array_map(fn ($v, $i) => $i === 0 ? 'Total' : $this->text($columns[$i], $v), $totals, array_keys($totals)) : null,
            );

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }

        return response()->streamDownload(function () use ($data, $columns, $totals): void {
            $writer = new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues([$data['title']]));
            $writer->addRow(Row::fromValues([$data['subtitle']]));
            $writer->addRow(Row::fromValues(['Generated '.now()->format('Y-m-d H:i')]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(array_column($columns, 'label')));

            foreach ($data['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(fn (array $c) => $this->cell($c, $row[$c['key']] ?? null), $columns)));
            }

            if ($totals) {
                $writer->addRow(Row::fromValues(array_map(fn ($v, $i) => $i === 0 ? 'Total' : $this->cell($columns[$i], $v), $totals, array_keys($totals))));
            }

            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return list<mixed>|null One value per column, null where the report has no totals. */
    private function totalsRow(array $data): ?array
    {
        if (empty($data['totals'])) {
            return null;
        }

        return array_map(fn (array $c) => $data['totals'][$c['key']] ?? null, $data['columns']);
    }

    private function cell(array $column, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }

        return in_array($column['type'], ['money', 'number'], true) ? (float) $value : (string) $value;
    }

    private function text(array $column, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match (true) {
            $column['type'] === 'money' => number_format((float) $value, 2),
            $column['type'] === 'number' => number_format((float) $value),
            $column['key'] === 'status' => ucfirst(str_replace('_', ' ', (string) $value)),
            default => (string) $value,
        };
    }
}
