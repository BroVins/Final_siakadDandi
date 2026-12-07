<?php
namespace App\Http\Controllers;
use App\Support\{MasterRegistry,Audit};
use App\Models\{User,Mahasiswa,Dosen,MataKuliah,SemesterAkademik,Kelas,KrsDetail};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};
use Illuminate\Database\QueryException;
class MasterController extends Controller {
 public function index(Request $r,string $entity) {
  $r->validate(['q'=>'nullable|string|max:100','include_deleted'=>'nullable|boolean']);
  $spec=MasterRegistry::get($entity);$q=$spec['model']::query();
  if($entity==='kelas' && $r->boolean('include_deleted'))$q->withTrashed()->orderByRaw('deleted_at IS NULL ASC');
  if($r->filled('q') && $spec['search']) { $term=mb_substr($r->string('q'),0,100);$q->where(function($q)use($spec,$term){foreach($spec['search'] as $f)$q->orWhere($f,'like','%'.$term.'%');}); }
  if($r->filled('q') && $entity==='kurikulum'){
   $term=mb_substr($r->string('q'),0,100);
   $q->where(fn($q)=>$q->whereHas('mataKuliah',fn($q)=>$q->where('nama','like','%'.$term.'%')->orWhere('kode','like','%'.$term.'%'))->orWhereHas('prodi',fn($q)=>$q->where('nama_prodi','like','%'.$term.'%')));
  }
  return view('master.index',['entity'=>$entity,'spec'=>$spec,'rows'=>$q->latest('id')->paginate(15)->withQueryString(),'options'=>MasterRegistry::options($spec)]);
 }
 public function create(string $entity) { $spec=MasterRegistry::get($entity);return view('master.form',['entity'=>$entity,'spec'=>$spec,'record'=>new $spec['model'],'options'=>MasterRegistry::options($spec),'readonly'=>false]); }
 public function show(string $entity,int $id) { return $this->form($entity,$id,true); }
 public function edit(string $entity,int $id) { return $this->form($entity,$id,false); }
 private function form($entity,$id,$readonly){$spec=MasterRegistry::get($entity);return view('master.form',['entity'=>$entity,'spec'=>$spec,'record'=>$spec['model']::findOrFail($id),'options'=>MasterRegistry::options($spec),'readonly'=>$readonly]);}
 public function store(Request $r,string $entity) { return $this->save($r,$entity); }
 public function update(Request $r,string $entity,int $id) { return $this->save($r,$entity,$id); }
 private function error($msg): never { throw ValidationException::withMessages(['data'=>$msg]); }
 private function save(Request $r,string $entity,?int $id=null){
  $spec=MasterRegistry::get($entity);$record=$id?$spec['model']::findOrFail($id):new $spec['model'];
  $rules=[];foreach($spec['fields'] as $key=>$f)$rules[$key]=$f[2];
  $unique=['fakultas'=>['nama'],'users'=>['email'],'dosen'=>['user_id','nidn'],'mahasiswa'=>['user_id','nim'],'mata-kuliah'=>['kode'],'semester'=>['nama'],'konversi-magang'=>['mata_kuliah_id']];
  foreach($unique[$entity]??[] as $field)$rules[$field]=[...explode('|',$rules[$field]),Rule::unique($record->getTable(),$field)->ignore($id)];
  if($entity==='users'){
   $rules['password']=['bail',$id?'nullable':'required','string','min:12',new \App\Rules\PasswordBytes];
   if(is_string($r->input('email')))$r->merge(['email'=>strtolower(trim($r->input('email')))]);
  }
  if($entity==='mata-kuliah')$rules['prasyarat_ids.*']='integer|distinct|exists:mata_kuliah,id';
  $data=$r->validate($rules);
  try { DB::transaction(function()use($data,$record,$entity,$id){
   if($id)$record->setRawAttributes($record->newQuery()->lockForUpdate()->findOrFail($id)->getAttributes(),true);
   if($entity==='users'){
    if(User::whereRaw('LOWER(email) = ?',[$data['email']])->where('id','!=',$id??0)->exists())throw ValidationException::withMessages(['email'=>'Email sudah digunakan.']);
    if(empty($data['password']))unset($data['password']);
    if($data['role']==='kaprodi' && empty($data['prodi_id']))$this->error('Kaprodi wajib memiliki program studi.');
    if($id && ($record->mahasiswa || $record->dosen) && $record->role!==$data['role'])$this->error('Peran akun dengan profil akademik tidak dapat diganti.');
    if($record->id===auth()->id() && $data['role']!=='admin')$this->error('Anda tidak dapat menghapus hak admin akun sendiri.');
   }
   if(in_array($entity,['mahasiswa','dosen'])){
    $expected=$entity==='mahasiswa'?'mahasiswa':'dosen';if(User::findOrFail($data['user_id'])->role!==$expected)$this->error('Peran akun tidak sesuai profil.');
    if($id && $record->user_id!==(int)$data['user_id'])$this->error('Akun profil yang sudah dibuat tidak dapat dipindahkan.');
   }
   if($entity==='prodi' && $id && Mahasiswa::where('prodi_id',$id)->where('semester','>',$data['batas_semester'])->exists())$this->error('Batas semester tidak boleh lebih kecil dari semester mahasiswa yang sudah tercatat.');
   if($entity==='semester'){
    [$start,$end]=array_map('intval',explode('/',$data['tahun_akademik']));
    if($end!==$start+1)$this->error('Tahun akademik harus berurutan, misalnya 2026/2027.');
   }
   if($entity==='mata-kuliah' && $id){
    $is2026Source = ($record->source_sha256 ?? null) || ($record->source_code ?? null) || \App\Models\Kurikulum::where('mata_kuliah_id', $id)->where('tahun', 2026)->exists();
    if($is2026Source && ($record->nama !== $data['nama'] || $record->kode !== $data['kode'] || (int)$record->sks !== (int)$data['sks'] || (int)$record->semester !== (int)$data['semester'] || $record->jenis !== $data['jenis'])){
     $this->error('Mata kuliah yang berasal dari katalog sumber tidak dapat diubah.');
    }
   }
   if($entity==='kurikulum'){
    $data['tahun']=(int)($data['tahun']??$record->tahun??0);
    if($id && (int)$record->tahun === 2026){
     $this->error('Kurikulum hasil impor 2026 tidak dapat diubah.');
    }
   }
   if($entity==='mahasiswa'){
    $data['kurikulum_tahun']=(int)($data['kurikulum_tahun']??$record->kurikulum_tahun??0);
    if($data['kurikulum_tahun'] && !\App\Models\Kurikulum::where('prodi_id',$data['prodi_id'])->where('tahun',$data['kurikulum_tahun'])->exists())$this->error('Kurikulum tahun tersebut belum tersedia untuk prodi mahasiswa. Impor terlebih dahulu.');
    if($id && $data['kurikulum_tahun']!==$record->kurikulum_tahun){
     $data['planner_preferences']=null;
    }
    $prodi=\App\Models\ProgramStudi::findOrFail($data['prodi_id']);if($data['semester']>$prodi->batas_semester)$this->error('Semester melebihi batas program studi.');
    if($id && $record->prodi_id!==(int)$data['prodi_id'] && ($record->nilai()->exists() || $record->krs()->exists()))$this->error('Perpindahan prodi dengan riwayat akademik memerlukan migrasi kurikulum.');
   }
   if($entity==='semester' && !empty($data['aktif'])){
    SemesterAkademik::query()->lockForUpdate()->get();SemesterAkademik::where('id','!=',$id??0)->update(['aktif'=>false]);
   }
   if($entity==='kelas'){
    $clash=Kelas::where('semester_akademik_id',$data['semester_akademik_id'])->where('hari',$data['hari'])->where('id','!=',$id??0)->where('mulai','<',$data['selesai'])->where('selesai','>',$data['mulai'])->where(fn($q)=>$q->where('dosen_id',$data['dosen_id'])->orWhere('ruang',$data['ruang']))->exists();
    if($clash)$this->error('Jadwal bertabrakan dengan dosen atau ruang yang sama.');
    if($id){
     $reserved=KrsDetail::where('kelas_id',$id)->whereHas('krs',fn($q)=>$q->whereIn('status',['submitted','approved']))->count();
     if((int)$data['kapasitas']<$reserved)$this->error('Kapasitas tidak boleh di bawah jumlah peserta terdaftar dan menunggu persetujuan.');
    }
   }
   if($entity==='konversi-magang'){
    $course=MataKuliah::findOrFail($data['mata_kuliah_id']);
    if((int)$data['sks_diakui']>(int)$course->sks)$this->error('SKS yang diakui tidak boleh melebihi SKS mata kuliah tujuan.');
   }
   $prereqs=$data['prasyarat_ids']??[];unset($data['prasyarat_ids']);
   $record->fill($data);
   $securityChanged=$entity==='users' && $id && ($record->isDirty('password') || $record->isDirty('role'));
   if($securityChanged)$record->remember_token=\Illuminate\Support\Str::random(60);
   $record->save();
   if($securityChanged){
    $record->tokens()->delete();
    if($record->id===auth()->id())auth()->guard('web')->setUser($record);
   }
   if($entity==='mata-kuliah'){
    if(in_array($record->id,array_map('intval',$prereqs),true))$this->error('Mata kuliah tidak dapat menjadi prasyarat dirinya sendiri.');
    $record->prasyarat()->sync($prereqs);
    $walk=function($courseId,$path=[])use(&$walk){if(in_array($courseId,$path,true))$this->error('Prasyarat membentuk siklus.');foreach(MataKuliah::findOrFail($courseId)->prasyarat as $p)$walk($p->id,[...$path,$courseId]);};$walk($record->id);
   }
   Audit::record($id?'master.updated':'master.created',$record);
  },3); }catch(QueryException $e){if(in_array((string)$e->getCode(),['23000','23505','19']))$this->error('Data duplikat atau relasi masih digunakan. Periksa kembali isian.');throw $e;}
  return redirect()->route('master.index',$entity)->with('success','Data berhasil disimpan.');
 }
 public function restore(string $entity,int $id){
  abort_unless($entity==='kelas',404);
  $record=Kelas::withTrashed()->findOrFail($id);
  if(!$record->trashed())return back()->with('success','Jadwal kelas sudah aktif.');
  if(Kelas::where('semester_akademik_id',$record->semester_akademik_id)->where('mata_kuliah_id',$record->mata_kuliah_id)->where('nama',$record->nama)->exists())$this->error('Jadwal pengganti dengan mata kuliah dan nama kelas yang sama sudah aktif.');
  $clash=Kelas::where('semester_akademik_id',$record->semester_akademik_id)->where('hari',$record->hari)->where('id','!=',$id)->where('mulai','<',$record->selesai)->where('selesai','>',$record->mulai)->where(fn($q)=>$q->where('dosen_id',$record->dosen_id)->orWhere('ruang',$record->ruang))->exists();
  if($clash)$this->error('Jadwal tidak dapat dipulihkan karena bertabrakan dengan dosen atau ruang yang sama.');
  DB::transaction(function()use($record){$record->restore();Audit::record('master.restored',$record);});
  return redirect()->route('master.index','kelas')->with('success','Jadwal kelas berhasil dipulihkan.');
 }
 public function destroy(string $entity,int $id){
  $spec=MasterRegistry::get($entity);$record=$spec['model']::findOrFail($id);
  if($entity==='users' && $id===auth()->id())$this->error('Akun sendiri tidak dapat dihapus.');
  if($entity==='semester' && $record->aktif)$this->error('Semester aktif tidak dapat dihapus.');
  try{DB::transaction(function()use($record){Audit::record('master.deleted',$record);$record->delete();});}catch(QueryException $e){if(in_array((string)$e->getCode(),['23000','23503','19']))$this->error('Data masih memiliki relasi dan tidak dapat dihapus.');throw $e;}
  return back()->with('success',$entity==='kelas'?'Jadwal diarsipkan. Riwayat KRS dan presensi tetap tersimpan.':'Data berhasil dihapus.');
 }
}
