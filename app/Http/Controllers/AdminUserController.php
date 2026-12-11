<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Yajra\DataTables\DataTables;

class AdminUserController extends Controller
{
    //
    public function index()
    {
        $data['title'] = 'List User';
        $data['status'] = [];
        return view('admin.user.index', $data);
    }

    public function get_list_user()
    {
        
        $query = User::all();

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                $string = '<div class="d-flex gap-2">';
                $string .= '<button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#history_modal" data-id="'. $row->id .'">Reset Password</button>';
                if(in_array($row->is_active, [1])){
                    $string .= ' <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rubah_status_modal" data-id="'. $row->id .'">Non Aktif</button>';
                } else {
                    $string .= ' <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#rubah_status_modal" data-id="'. $row->id .'">Aktif</button>';
                }

                $string .= '</div>';
                    return $string;
            })
            ->make(true);
    }
}
