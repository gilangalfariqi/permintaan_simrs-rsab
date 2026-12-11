<?php

namespace App\Http\Controllers;

use App\Models\AplikasiSimrs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\DataTables;

class AplikasiController extends Controller
{
    public function index()
    {
        return view('list_aplikasi');
    }

    public function get_list_public(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $perPage = 12;

        $query = AplikasiSimrs::query()
            ->orderBy('nama_aplikasi');

        if ($search !== '') {
            $query->where('nama_aplikasi', 'ilike', '%' . $search . '%');
        }
        $paginator = $query->paginate($perPage);
        $paginator->getCollection()->transform(function ($item) {
            return [
                'id' => $item->id,
                'nama_aplikasi' => $item->nama_aplikasi,
                'url' => $item->url,
                'image_url' => $item->gambar ? url('/preview-dokumen/'.$item->gambar) : null,
                'file_juknis_url' => $item->file_juknis ? url('/preview-dokumen/'.$item->file_juknis) : null,
                'file_juknis' => $item->file_juknis
            ];
        });
        return response()->json([
            'status' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
                'search' => $search,
            ],
        ]);
    }

    public function admin()
    {
        return view('admin.aplikasi.index');
    }

    public function get_list_aplikasi()
    {
        $query = AplikasiSimrs::query()->latest('id');

        return DataTables::of($query)
            ->addColumn('gambar', function ($row) {
                if (empty($row->gambar)) {
                    return '-';
                }
                if (!Storage::disk('s3')->exists($row->gambar)) {
                    return 'File tidak ditemukan';
                }
                $url = url('/preview-dokumen/'.$row->gambar);
                return '<img src="' . $url . '" alt="' . e($row->nama_aplikasi) . '" class="h-60px rounded"/>';
            })
            ->addColumn('file_juknis', function ($row) {
                if (empty($row->file_juknis)) {
                    return '-';
                }
                if (!Storage::disk('s3')->exists($row->file_juknis)) {
                    return 'File tidak ditemukan';
                }
                $url = url('/preview-dokumen/'.$row->file_juknis);
                return '<a href="' . $url . '"
                            class="btn btn-sm btn-primary"
                            title="Download Juknis" target="_blank"> Juknis
                            </a>
                        ';

            })
            ->addColumn('action', function ($row) {
                $string = '<div class="d-flex gap-2">';
                $string .= '<button type="button" class="btn btn-warning btn-sm btn-edit" data-id="' . $row->id . '">Edit</button>';
                $string .= '<button type="button" class="btn btn-danger btn-sm btn-delete" data-id="' . $row->id . '" data-name="' . e($row->nama_aplikasi) . '">Hapus</button>';
                $string .= '</div>';
                return $string;
            })
            ->rawColumns(['gambar', 'file_juknis', 'action'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $request->validate([
            'data' => 'required|array|min:1',
            'data.*.name' => 'required|string|max:255',
            'data.*.url' => 'required|string|max:255',
            'data.*.keterangan' => 'nullable|string',
            'data.*.file_juknis' => 'nullable|max:10240',
            'data.*.gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        foreach ($request->input('data', []) as $index => $item) {
            $file = data_get($request->file('data', []), $index . '.gambar');
            $fileJuknis = data_get($request->file('data', []), $index . '.file_juknis');
            $payload = [
                'nama_aplikasi' => $item['name'],
                'url' => $item['url'],
                'keterangan' => $item['keterangan'] ?? null,
                'file_juknis' => $this->saveFile($fileJuknis),
                'gambar' => $this->saveImage($file),
            ];

            AplikasiSimrs::create($payload);
        }

        return response()->json([
            'status' => true,
            'msg' => 'Data aplikasi berhasil disimpan',
        ]);
    }

    public function show($id)
    {
        $data = AplikasiSimrs::findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    public function update(Request $request, $id)
    {
        try {

          $request->validate([
                'name' => 'required|string|max:255',
                'url' => 'required|string|max:255',
                'keterangan' => 'nullable|string',
                'file_juknis' => 'nullable|max:20240',
                'gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:5120',
            ]);

            $data = AplikasiSimrs::findOrFail($id);

            $payload = [
                'nama_aplikasi' => $request->name,
                'url' => $request->url,
                'keterangan' => $request->keterangan,
            ];

            if ($request->hasFile('gambar')) {
                $this->deleteImage($data->gambar);
                $payload['gambar'] = $this->saveImage($request->file('gambar'));
            }

            if ($request->hasFile('file_juknis')) {
                $this->deleteFile($data->file_juknis);
                $payload['file_juknis'] = $this->saveFile($request->file('file_juknis'));
            }
            $data->update($payload);

            return response()->json([
                'status' => true,
                'msg' => 'Data aplikasi berhasil diupdate',
            ]);
        } catch (\Throwable $th) {
            dd($th);
        }

    }

    public function destroy($id)
    {
        $data = AplikasiSimrs::findOrFail($id);
        $this->deleteImage($data->gambar);
        $this->deleteFile($data->file_juknis);
        $data->delete();

        return response()->json([
            'status' => true,
            'msg' => 'Data aplikasi berhasil dihapus',
        ]);
    }

    private function saveImage($file): ?string
    {
        if (!$file) {
            return null;
        }

        return Storage::disk('s3')->putFile('', $file);
    }

    private function saveFile($file): ?string
    {
        if (!$file) {
        return null;
        }

        $originalName = $file->getClientOriginalName();

        // sanitize (hapus spasi & karakter aneh)
        $cleanName = preg_replace('/[^A-Za-z0-9\.\-_]/', '_', $originalName);

        // tambahin prefix biar tidak bentrok
        $filename = time() . '_' . $cleanName;

        $path = Storage::disk('s3')->putFileAs(
            $file,
            $filename,
            [
                'visibility' => 'public',
                'ContentType' => $file->getMimeType(),
            ]
        );

        return $path;
    }

    private function deleteImage(?string $path): void
    {
        if (empty($path)) {
            return;
        }

        Storage::disk('s3')->delete($path);
    }

    private function deleteFile(?string $path): void
    {
        if (empty($path)) {
            return;
        }

        Storage::disk('s3')->delete($path);
    }

    public function previewDokumen($filename)
    {
        $path = $filename;

        if (!Storage::disk('s3')->exists($path)) {
            abort(404);
        }
        return Storage::disk('s3')->download($path);
    }



}
