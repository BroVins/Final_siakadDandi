<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\{User,Fakultas,ProgramStudi,Dosen,Mahasiswa,MataKuliah,Kurikulum,SemesterAkademik,Kelas,Krs,Nilai,Tagihan,Pengumuman,Skripsi};
use App\Services\{AcademicService,Curriculum2026Importer};

/** Synthetic demo identities, grades and timetables; only the catalog comes from the supplied PDF. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if(app()->environment('production'))throw new \RuntimeException('DemoSeeder tidak boleh dijalankan pada production.');
        // Preserve existing installations. Import and assign a new curriculum explicitly through admin.
        if(User::where('email','admin@siakad.test')->exists())return;
        DB::transaction(function(){
            $f=Fakultas::create(['nama'=>'Fakultas Ilmu Komputer']);
            $p=ProgramStudi::create(['nama_prodi'=>'Sistem Informasi','fakultas_id'=>$f->id,'jenjang'=>'S1','sks_lulus'=>144,'batas_semester'=>14]);
            $password=config('academic.demo_password');
            $make=fn($role,$name)=>User::create(['name'=>$name,'email'=>$role.'@siakad.test','password'=>$password,'role'=>$role,'prodi_id'=>$role==='kaprodi'?$p->id:null]);
            $make('admin','Admin Akademik');$lecturer=$make('dosen','Dr. Budi Santoso, M.Kom.');$make('kaprodi','Ketua Program Studi');$make('keuangan','Petugas Keuangan');$student=$make('mahasiswa','Aditya Nugraha');
            $d=Dosen::create(['user_id'=>$lecturer->id,'nidn'=>'0312345678','nama'=>$lecturer->name,'jabatan'=>'Dosen Tetap']);
            $m=Mahasiswa::create(['user_id'=>$student->id,'nim'=>'2024010001','nama'=>$student->name,'prodi_id'=>$p->id,'angkatan'=>2024,'semester'=>5,'dosen_pa_id'=>$d->id,'status'=>'aktif','kurikulum_tahun'=>2026]);
            $other=User::create(['name'=>'Nadia Putri','email'=>'nadia@siakad.test','password'=>$password,'role'=>'mahasiswa']);
            Mahasiswa::create(['user_id'=>$other->id,'nim'=>'2026010002','nama'=>$other->name,'prodi_id'=>$p->id,'angkatan'=>2026,'semester'=>1,'dosen_pa_id'=>$d->id,'status'=>'aktif','kurikulum_tahun'=>2026]);
            app(Curriculum2026Importer::class)->import($p);
            $terms=[];
            foreach([[2024,'ganjil'],[2024,'genap'],[2025,'ganjil'],[2025,'genap'],[2026,'ganjil']] as $i=>[$year,$period]){
                $start=$period==='ganjil'?"$year-08-01":($year+1).'-02-01';
                $terms[$i+1]=SemesterAkademik::create(['nama'=>$year.'/'.($year+1).' '.ucfirst($period),'tahun_akademik'=>$year.'/'.($year+1),'periode'=>$period,
                    'krs_mulai'=>$i===4?today()->subDays(7)->toDateString():$start,'krs_selesai'=>$i===4?today()->addDays(30)->toDateString():date('Y-m-d',strtotime($start.' +30 days')),'aktif'=>$i===4]);
            }
            $days=['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];$times=[['08:00','10:00'],['10:00','12:00'],['13:00','15:00'],['15:00','17:00']];
            $class=function($course,$term,$index)use($d,$days,$times){
                [$start,$end]=$times[intdiv($index,6)%4];
                return Kelas::create(['semester_akademik_id'=>$term->id,'mata_kuliah_id'=>$course->id,'dosen_id'=>$d->id,'nama'=>'A','hari'=>$days[$index%6],
                    'mulai'=>$start,'selesai'=>$end,'ruang'=>'DEMO-'.(301+$index),'kapasitas'=>40]);
            };
            $academic=app(AcademicService::class);
            // These 28 published grades are synthetic examples, not transferred from the PDF.
            foreach([1,2,3,4] as $sem){
                $courses=MataKuliah::where('semester',$sem)->orderBy('kode')->get()->filter(fn($c)=>!in_array($c->kode,config('academic.religion_alternatives'),true) || $c->kode==='MKU100')->values();
                $k=Krs::create(['mahasiswa_id'=>$m->id,'semester_akademik_id'=>$terms[$sem]->id,'semester'=>$sem,'tahun_akademik'=>$terms[$sem]->tahun_akademik,'status'=>'approved','approved_by'=>$lecturer->id,'approved_at'=>now()]);
                foreach($courses as $index=>$course){
                    $c=$class($course,$terms[$sem],$index);$k->details()->create(['kelas_id'=>$c->id,'mata_kuliah_id'=>$course->id]);
                    $score=[90,87,82,88,77,86,84][$index%7];
                    Nilai::create(['mahasiswa_id'=>$m->id,'mata_kuliah_id'=>$course->id,'semester_akademik_id'=>$terms[$sem]->id,'kelas_id'=>$c->id,'nilai'=>$score,'published'=>true,...$academic->grade($score)]);
                }
            }
            foreach(MataKuliah::whereIn('semester',[1,5])->orderBy('semester')->orderBy('kode')->get() as $index=>$course)$class($course,$terms[5],$index);
            Tagihan::create(['mahasiswa_id'=>$m->id,'semester_akademik_id'=>$terms[5]->id,'keterangan'=>'UKT Semester Ganjil (contoh demo)','jumlah'=>7500000,'jatuh_tempo'=>today()->addDays(20)]);
            Pengumuman::create(['judul'=>'Mulai dari Smart Study Planner 2026','isi'=>'Data nilai, kelas, jadwal, dan akun pada demo bersifat sintetis. Katalog mengikuti PDF kurikulum 2026. Coba target semester 10, beban mendatang 24 SKS, dan satu mata kuliah pilihan untuk memahami alur simulasi, review PA, dan KRS.','mulai'=>today()->subDays(7),'selesai'=>today()->addDays(30)]);
            Skripsi::create(['mahasiswa_id'=>$m->id,'dosen_id'=>$d->id,'judul'=>'Contoh: Perancangan Smart Study Planner','status'=>'pengajuan','progres'=>5]);
        });
    }
}
