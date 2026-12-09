<?php

namespace App\Http\Controllers;

use App\Enums\Penilaian;
use App\Http\Requests\BacaBukuRequest;
use App\Models\Alfabet;
use App\Models\AlfabetLatin;
use App\Models\BacaBuku;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Support\InputSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BacaBukuController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $query = BacaBuku::visibleTo($user)->with(['siswa.kelas', 'guru', 'alfabet', 'alfabetLatin']);

        if ($request->filled('kelas_id')) {
            $query->whereHas('siswa', function ($q) use ($request) {
                $q->where('kelas_id', $request->input('kelas_id'));
            });
        }

        if ($request->filled('siswa_id')) {
            $query->where('siswa_id', $request->input('siswa_id'));
        }

        if ($dari = InputSanitizer::safeDate($request->input('dari_tanggal'))) {
            $query->whereDate('tgl_pengujian', '>=', $dari);
        }

        if ($sampai = InputSanitizer::safeDate($request->input('sampai_tanggal'))) {
            $query->whereDate('tgl_pengujian', '<=', $sampai);
        }

        if ($request->filled('nilai')) {
            $query->where('nilai', $request->input('nilai'));
        }

        if ($request->filled('q')) {
            $term = InputSanitizer::escapeLike($request->input('q'));
            $query->where(function ($q) use ($term) {
                $q->whereHas('siswa', function ($sq) use ($term) {
                    $sq->where('nama_siswa', 'like', "%{$term}%")
                       ->orWhere('nis', 'like', "%{$term}%");
                })->orWhereHas('alfabet', function ($aq) use ($term) {
                    $aq->where('nama_alfabet', 'like', "%{$term}%");
                })->orWhereHas('alfabetLatin', function ($alq) use ($term) {
                    $alq->where('huruf', 'like', "%{$term}%");
                });
            });
        }

        $bacaBukus = $query->latest('tgl_pengujian')->latest('id')->paginate(15)->withQueryString();

        $kelasList = Kelas::visibleTo($user)->orderBy('nama_kelas')->get();
        $siswas = Siswa::visibleTo($user)->orderBy('nama_siswa')->get();
        $alfabets = Alfabet::orderBy('nama_alfabet')->get();
        $alfabetLatins = AlfabetLatin::orderBy('huruf')->get();
        $penilaianList = Penilaian::cases();

        return view('baca-buku.index', compact('bacaBukus', 'kelasList', 'siswas', 'alfabets', 'alfabetLatins', 'penilaianList'));
    }

    public function create(): View
    {
        $user = auth()->user();
        $siswas = Siswa::visibleTo($user)->with('kelas')->orderBy('nama_siswa')->get();
        $alfabets = Alfabet::orderBy('nama_alfabet')->get();
        $alfabetLatins = AlfabetLatin::orderBy('huruf')->get();
        $penilaianList = Penilaian::cases();

        return view('baca-buku.create', compact('siswas', 'alfabets', 'alfabetLatins', 'penilaianList'));
    }

    public function store(BacaBukuRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['jenis_huruf']);
        $data['guru_id'] = auth()->id();

        BacaBuku::create($data);

        return redirect()->route('baca-buku.index')->with('success', 'Catatan Baca Buku berhasil ditambahkan.');
    }

    public function edit(BacaBuku $bacaBuku): View
    {
        if (! $bacaBuku->exists) {
            $id = request()->route('baca_buku') ?? request()->route('baca-buku');
            $bacaBuku = BacaBuku::findOrFail($id);
        }

        $user = auth()->user();
        if (! $user->canAccessSiswa($bacaBuku->siswa)) {
            abort(403, 'Anda tidak memiliki akses ke data santri ini.');
        }

        $siswas = Siswa::visibleTo($user)->with('kelas')->orderBy('nama_siswa')->get();
        $alfabets = Alfabet::orderBy('nama_alfabet')->get();
        $alfabetLatins = AlfabetLatin::orderBy('huruf')->get();
        $penilaianList = Penilaian::cases();

        return view('baca-buku.edit', compact('bacaBuku', 'siswas', 'alfabets', 'alfabetLatins', 'penilaianList'));
    }

    public function update(BacaBukuRequest $request, BacaBuku $bacaBuku): RedirectResponse
    {
        if (! $bacaBuku->exists) {
            $id = request()->route('baca_buku') ?? request()->route('baca-buku');
            $bacaBuku = BacaBuku::findOrFail($id);
        }

        $data = $request->safe()->except(['jenis_huruf']);
        $bacaBuku->update($data);

        return redirect()->route('baca-buku.index')->with('success', 'Catatan Baca Buku berhasil diperbarui.');
    }

    public function destroy(BacaBuku $bacaBuku): RedirectResponse
    {
        if (! $bacaBuku->exists) {
            $id = request()->route('baca_buku') ?? request()->route('baca-buku');
            $bacaBuku = BacaBuku::findOrFail($id);
        }

        if (! auth()->user()->canAccessSiswa($bacaBuku->siswa)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus data santri ini.');
        }

        $bacaBuku->delete();

        return redirect()->route('baca-buku.index')->with('success', 'Catatan Baca Buku berhasil dihapus.');
    }
}
