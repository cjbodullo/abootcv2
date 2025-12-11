<?php namespace App\Http\Controllers\Main;

use App\Http\Controllers\WsController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Cartalyst\Sentinel\Laravel\Facades\Sentinel;
use Illuminate\Http\Request;

class CertController extends WsController
{
    public function index(Request $request)
    {
        try {
            $pid = Session::get('p_loc');
            $cert = [];
            return View('main.cert.index', compact('cert'));
        }catch(\Exception $e){
            Log::info($e->getMessage());
            return back()->with('error', "Failed!");
        }
    }
}
