<?php
namespace App\Http\Controllers;
use App\Models\{ProgramStudi,Kurikulum};
use App\Services\Curriculum2026Importer;
use Illuminate\Http\Request;

class CurriculumController extends Controller
{
    public function index(Curriculum2026Importer $importer)
    {
        return view('planner.curriculum-admin',['source'=>$importer->catalog(),'programs'=>ProgramStudi::orderBy('nama_prodi')->get(),
            'imported'=>Kurikulum::where('tahun',2026)->selectRaw('prodi_id, count(*) as total')->groupBy('prodi_id')->pluck('total','prodi_id')]);
    }
    public function import(Request $request,Curriculum2026Importer $importer)
    {
        $data=$request->validate(['prodi_id'=>'required|integer|exists:program_studi,id','confirm'=>'required|accepted']);
        $result=$importer->import(ProgramStudi::findOrFail($data['prodi_id']));
        return redirect()->route('curriculum.index')->with('success',$result['created'].' entri baru ditambahkan dari '.$result['total'].' entri sumber. Tetapkan tahun kurikulum 2026 pada profil mahasiswa yang sesuai; nilai lama tidak dikonversi otomatis.');
    }
}
