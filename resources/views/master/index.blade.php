@extends('layouts.app')
@section('title',$spec['title'])
@section('content')
<div class="page-heading">
    <div><h1>{{ $spec['title'] }}</h1><p>Kelola data akademik kampus.</p></div>
    <a class="btn" href="{{ route('master.create',$entity) }}">Tambah {{ $spec['title'] }}</a>
</div>
<section class="panel">
    <div class="toolbar">
        <form method="get" class="search-form">
            <label class="sr-only" for="q">Cari data</label>
            <input id="q" name="q" value="{{ request('q') }}" placeholder="Cari {{ strtolower($spec['title']) }}…">
            @if($entity==='kelas')
                <label class="check-label"><input type="checkbox" name="include_deleted" value="1" @checked(request()->boolean('include_deleted'))> Tampilkan jadwal terhapus</label>
            @endif
            <button class="btn secondary">Cari</button>
            <a href="{{ route('master.index',$entity) }}">Reset</a>
        </form>
        <span class="muted">{{ $rows->total() }} data</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr>
                @foreach($spec['fields'] as $key=>$field)
                    @if(!in_array($key,['password','prasyarat_ids','isi']) && $field[1] !== 'textarea')<th>{{ $field[0] }}</th>@endif
                @endforeach
                @if($entity==='kelas' && request()->boolean('include_deleted'))<th>Status</th>@endif
                <th>Aksi</th>
            </tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($spec['fields'] as $key=>$field)
                        @if(!in_array($key,['password','prasyarat_ids','isi']) && $field[1] !== 'textarea')
                            <td>{{ isset($options[$key])?($options[$key][$row->$key]??'—'):($row->$key instanceof \DateTimeInterface?$row->$key->format('d/m/Y'):($row->$key??'—')) }}</td>
                        @endif
                    @endforeach
                    @if($entity==='kelas' && request()->boolean('include_deleted'))
                        <td>@if($row->trashed())<span class="badge">Diarsipkan</span>@else<span class="badge badge-success">Aktif</span>@endif</td>
                    @endif
                    <td>
                        <div class="row-actions">
                            @if($entity==='kelas' && $row->trashed())
                                <form method="post" action="{{ route('master.restore',[$entity,$row->id]) }}" data-confirm>
                                    @csrf<button type="submit">Pulihkan</button>
                                </form>
                            @else
                                <a href="{{ route('master.show',[$entity,$row->id]) }}">Detail</a>
                                <a href="{{ route('master.edit',[$entity,$row->id]) }}">Edit</a>
                                <form method="post" action="{{ route('master.destroy',[$entity,$row->id]) }}" data-confirm>
                                    @csrf @method('DELETE')<button class="text-danger" type="submit">{{ $entity==='kelas'?'Arsipkan':'Hapus' }}</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="20" class="empty">Data belum tersedia.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination">{{ $rows->links() }}</div>
</section>
@endsection
