<?php

namespace App\Exports;

use App\Models\Permintaan_komplain;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;

class KomplainExport implements
    FromCollection,
    WithHeadings,
    WithMapping,
    ShouldAutoSize,
    WithEvents,
    WithColumnFormatting
{
    private $tanggalAwal;
    private $tanggalAkhir;
    private $status;
    private $unitKerja;
    private $teknisi;
    private $kategori;

    public function __construct($tanggalAwal, $tanggalAkhir, $status, $unitKerja, $teknisi, $kategori = null)
    {
        $this->tanggalAwal = $tanggalAwal;
        $this->tanggalAkhir = $tanggalAkhir;
        $this->status = $status;
        $this->unitKerja = $unitKerja;
        $this->teknisi = $teknisi;
        $this->kategori = $kategori;
    }
    
    public function collection()
    {
        $query = Permintaan_komplain::with('status')
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id');

        if ($this->status) {
            $query->where('permintaan_komplains.status_id', $this->status);
        }
        if ($this->unitKerja) {
            $query->where('permintaan_komplains.unit_kerja', $this->unitKerja);
        }
        if ($this->teknisi) {
            $query->where('assign_komplains.user_id', $this->teknisi);
        }
        if ($this->kategori) {
            $query->where('permintaan_komplains.permintaan', $this->kategori);
        }
        if ($this->tanggalAwal && $this->tanggalAkhir) {

            $query->whereBetween('permintaan_komplains.created_at', [
                Carbon::parse($this->tanggalAwal)->startOfDay(),
                Carbon::parse($this->tanggalAkhir)->endOfDay(),
            ]);
        } elseif ($this->tanggalAwal) {

            $query->whereDate(
                'permintaan_komplains.created_at',
                Carbon::parse($this->tanggalAwal)
            );
        }
        return $query
            ->select([
                'permintaan_komplains.*',
                'users.name as teknisi'
            ])
            ->orderBy('permintaan_komplains.created_at', 'DESC')
            ->get();
    }

    public function headings(): array
    {
        return [
            'No Ticket',
            'Unit Kerja',
            'PIC',
            'Permintaan',
            'Kerusakan',
            'Teknisi',
            'Status',
            'Keterangan',
            'Tanggal Dibuat',
            'Tanggal Proses',
            'Tanggal Pending',
            'Tanggal Selesai',

            // Tambahan
            'Jam Dibuat',
            'Jam Diproses',
            'Jam Selesai',
            'Response Time Proses',
            'SLA 30 Menit',
            'SLA 15 Menit',
            'Response Time Selesai',
            'SLA 3 Jam',
            'SLA 30 Menit',
            'SLA 15 Menit',
        ];
    }
    public function map($row): array
    {
        return [

            $row->ticket_no,
            $row->unit_kerja,
            $row->pic,
            $row->permintaan,
            $row->kerusakan,
            $row->teknisi,
            optional($row->status)->status,
            match ($row->status_id) {
                1 => '-',
                2 => $row->keterangan_proses,
                3 => $row->keterangan_pending,
                4 => $row->keterangan_selesai,
                5 => $row->keterangan_batal,
                default => '-',
            },

            $row->created_at
                ? Date::dateTimeToExcel(Carbon::parse($row->getRawOriginal('created_at')))
                : null,

            $row->proses_at
                ? Date::dateTimeToExcel(Carbon::parse($row->getRawOriginal('proses_at')))
                : null,

            $row->pending_at
                ? Date::dateTimeToExcel(Carbon::parse($row->getRawOriginal('pending_at')))
                : null,

            $row->selesai_at
                ? Date::dateTimeToExcel(Carbon::parse($row->getRawOriginal('selesai_at')))
                : null,
        ];
    }
    public function registerEvents(): array
    {
        return [

            AfterSheet::class => function (AfterSheet $event) {

                $sheet = $event->sheet->getDelegate();

                $sheet->insertNewRowBefore(1, 3);

                $sheet->mergeCells('A1:V1');

                $sheet->setCellValue('A1', 'LAPORAN PERMINTAAN KOMPLAIN');

                $sheet->mergeCells('A2:V2');

                $sheet->setCellValue('A2', 'Dicetak : ' . now()->format('d-m-Y H:i'));

                $sheet->getStyle('A1')->getFont()
                    ->setBold(true)
                    ->setSize(20);

                $sheet->getStyle('A2')->getFont()
                    ->setItalic(true);

                $sheet->getStyle('A4:V4')->applyFromArray([

                    'font' => [
                        'bold' => true,
                        'color' => [
                            'rgb' => 'FFFFFF'
                        ]
                    ],

                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => [
                            'rgb' => '0D6EFD'
                        ]
                    ]

                ]);

                $lastRow = $sheet->getHighestRow();

                for ($i = 5; $i <= $lastRow; $i++) {

                    // Jam Dibuat (M)
                    $sheet->setCellValue("M{$i}", "=MOD(I{$i},1)");

                    // Jam Diproses (N)
                    $sheet->setCellValue("N{$i}", "=MOD(J{$i},1)");

                    // Jam Selesai (O)
                    $sheet->setCellValue("O{$i}", "=MOD(L{$i},1)");

                    // Response Time = Diproses - Dibuat (P)
                    $sheet->setCellValue(
                        "P{$i}",
                        '=IF(OR(I' . $i . '="",J' . $i . '=""),"",J' . $i . '-I' . $i . ')'
                    );

                    // SLA Response 30 Menit (Q)
                    $sheet->setCellValue(
                        "Q{$i}",
                        '=IF(P' . $i . '="","",IF(P' . $i . '>=TIME(0,30,0),">30","≤30"))'
                    );

                    // SLA Response 15 Menit (R)
                    $sheet->setCellValue(
                        "R{$i}",
                        '=IF(P' . $i . '="","",IF(P' . $i . '>=TIME(0,15,0),">15","≤15"))'
                    );

                    // Waktu Penyelesaian = Selesai - Diproses (S)
                    $sheet->setCellValue(
                        "S{$i}",
                        '=IF(OR(J' . $i . '="",L' . $i . '=""),"",L' . $i . '-J' . $i . ')'
                    );

                    // SLA Penyelesaian 3 Jam (T)
                    $sheet->setCellValue(
                        "T{$i}",
                        '=IF(S' . $i . '="","",IF(S' . $i . '>=TIME(3,0,0),">3","≤3"))'
                    );

                    // SLA Penyelesaian 30 Menit (U)
                    $sheet->setCellValue(
                        "U{$i}",
                        '=IF(S' . $i . '="","",IF(S' . $i . '>=TIME(0,30,0),">30","≤30"))'
                    );

                    // SLA Penyelesaian 15 Menit (V)
                    $sheet->setCellValue(
                        "V{$i}",
                        '=IF(S' . $i . '="","",IF(S' . $i . '>=TIME(0,15,0),">15","≤15"))'
                    );
                }
                // Format Jam
                $sheet->getStyle("M5:O{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('hh:mm:ss');

                // Format Durasi
                $sheet->getStyle("P5:S{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('[h]:mm:ss');

                $sheet->getStyle("A4:V{$lastRow}")
                    ->getBorders()
                    ->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN);

                $sheet->freezePane('A5');

                $sheet->setAutoFilter("A4:V{$lastRow}");
            }

        ];
    }
    public function columnFormats(): array
    {
        return [

            'I' => 'dd-mm-yyyy hh:mm',
            'J' => 'dd-mm-yyyy hh:mm',
            'J' => 'dd-mm-yyyy hh:mm',
            'K' => 'dd-mm-yyyy hh:mm',
            'L' => 'dd-mm-yyyy hh:mm',

            'M' => 'hh:mm:ss',
            'N' => 'hh:mm:ss',
            'O' => 'hh:mm:ss',

            'P' => '[h]:mm:ss',
            'Q' => '[h]:mm:ss',

        ];
    }
}
