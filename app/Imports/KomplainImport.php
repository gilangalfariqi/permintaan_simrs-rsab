<?php

namespace App\Imports;

use App\Models\Assign_Komplain;
use App\Models\Permintaan_komplain;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;

class KomplainImport implements ToCollection
{
    /**
     * @param \Illuminate\Support\Collection $rows
     */
    public function collection(Collection $rows)
    {
        //
        $rows->shift();
        try {
            DB::beginTransaction();
            foreach ($rows as $index => $row) {
                if(is_numeric($row[14])){
                    $tanggalOpen = Date::excelToDateTimeObject($row[14]);
                    $tanggalRespon = Date::excelToDateTimeObject($row[14]);

                } else {
                    $tanggalOpen = Carbon::parse($row[14])->toDateTime();
                    $tanggalRespon = Carbon::parse($row[14])->toDateTime();
                }

                if(is_numeric($row[15])){
                    $tanggalSelesai = Date::excelToDateTimeObject($row[15]);
                } else {
                    $tanggalSelesai = Carbon::parse($row[15])->toDateTime();
                }
                $unit = substr($row[5], 0, 100);

                $data_header = [
                    'ticket_no' => "UPLOAD-" . $index + 1,
                    'unit_kerja' => $unit,
                    'permintaan' => $row[4] ?? '-',
                    'pic' => $row[6],
                    'kerusakan' => substr($row[1], 0, 100),
                    'status_id' => 4,
                    'keterangan' => $row[2],
                    'keterangan_selesai' => $row[11],
                    'created_at' => $tanggalOpen->format('Y-m-d H:i:s'),
                    'selesai_at' => $tanggalSelesai->format('Y-m-d H:i:s'),
                    'proses_at' => $tanggalRespon->format('Y-m-d H:i:s')
                ];

                $header = Permintaan_komplain::create($data_header);
                $header->created_at = $tanggalOpen->format('Y-m-d H:i:s');
                $header->save();

                $data_user_mapping = [
                    'anggoro' => 11,
                    'bayu' => 13,
                    'eric' => 15,
                    'kholifah' => 8,
                    'nova' => 9,
                    'Novindra' => 10,
                    'Suhendra' => 12,
                    'tubagus' => 14,
                    'Suhendra <br>anggoro' => 12
                ];

                $data_assign = [
                    'permintaan_id' => $header->id,
                    'user_id' => $data_user_mapping[$row[7]],
                    'status_id' => 4
                ];
                $assign = Assign_Komplain::create($data_assign);
            }
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            dd($th);
        }
    }
}
