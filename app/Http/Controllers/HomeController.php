<?php

namespace App\Http\Controllers;

use App\Models\BarangTemuan;
use App\Models\Kategori;
use App\Models\LaporanKehilangan;
use App\Models\User;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $tab =$request->input('tab', 'temuan');
        $isHilang =$tab === 'hilang';
        $activeTab =$isHilang ? 'hilang' : 'temuan';
        $isHtmx =$request->hasHeader('HX-Request');
        $isResultsOnly =$request->header('HX-Target') === 'catalog-results';

        $barangTemuan = collect();$laporanKehilangan = collect();

        if ($isHilang) {$hilangQuery = LaporanKehilangan::with(['kategori', 'pengguna'])->where('status', 'dicari');

            if ($request->filled('search')) {
                $search =$request->search;
                $hilangQuery->where(function ($q) use ($search) {
                    $q->where('nama_barang', 'like', "\%{$search}%")
                        ->orWhere('lokasi_hilang', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%");
                });
            }

            if ($request->filled('kategori_id')) {
                $hilangQuery->where('kategori_id',$request->kategori_id);
            }

            $laporanKehilangan =$hilangQuery->latest()->paginate(3, ['*'], 'page_hilang')->withQueryString();
            $paginator =$laporanKehilangan;
        } else {
            $temuanQuery = BarangTemuan::with('kategori')->where('status', 'tersedia');

            if ($request->filled('search')) {
                $search =$request->search;
                $temuanQuery->where(function ($q) use ($search) {
                    $q->where('nama_barang', 'like', "\%{$search}%")
                        ->orWhere('lokasi_ditemukan', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%");
                });
            }

            if ($request->filled('kategori_id')) {
                $temuanQuery->where('kategori_id',$request->kategori_id);
            }

            $barangTemuan =$temuanQuery->latest()->paginate(3, ['*'], 'page_temuan')->withQueryString();
            $paginator =$barangTemuan;
        }

        $items =$paginator->getCollection();

        if ($isHilang) {$items->each(function ($item) {$wa = $this->formatWa($item->pengguna?->no_hp);
                $pelapor =$item->pengguna?->nama ?? '-';
                $item->wa_url =$wa
                    ? 'https://wa.me/' . $wa . '?text=' . urlencode('Halo ' . $pelapor . ', saya melihat laporan kehilangan "' . $item->nama_barang . '" di FindIT UNEJ.')
                    : null;
            });
        }

        $currPage = $paginator->currentPage();$lastPage = $paginator->lastPage();$pageName = $paginator->getPageName();$window = 5;
        $startPage = min($currPage, max(1, $lastPage -$window + 1));
        $endPage = min($lastPage, $startPage +$window - 1);

        $pageQuery = [...$request->except($pageName), 'tab' => $activeTab];$pageUrl = fn (int $p) => route('home', [...$pageQuery, $pageName =>$p]);

        $prevUrl =$currPage > 1 ? $pageUrl($currPage - 1) : null;
        $nextUrl = $currPage <$lastPage ? $pageUrl($currPage + 1) : null;

        $pages = [];
        for ($p =$startPage; $p <=$endPage; $p++) {$pages[] = [
                'number' => $p,
                'url' => $pageUrl($p),
                'active' => $p ===$currPage,
            ];
        }

        $tabQuery =$request->except(['page_temuan', 'page_hilang']);
        $temuanUrl = route('home', [...$tabQuery, 'tab' => 'temuan']);
        $hilangUrl = route('home', [...$tabQuery, 'tab' => 'hilang']);
        $resetUrl = route('home', ['tab' =>$activeTab]);

        $user = $request->user();$isPetugas = $user !== null &&$user->role !== 'mahasiswa';
        $laporUrl =$user ? route('mahasiswa.laporan.index') : route('login');

        $kategori =$isResultsOnly ? collect() : Kategori::orderBy('nama_kategori')->get();
        $petugas =$isHtmx ? null : User::where('role', 'petugas')->first(['no_hp']);
        $waPetugas = $this->formatWa($petugas?->no_hp);

        return view('home', compact(
            'tab',
            'isHilang',
            'activeTab',
            'barangTemuan',
            'laporanKehilangan',
            'items',
            'lastPage',
            'startPage',
            'endPage',
            'prevUrl',
            'nextUrl',
            'pages',
            'temuanUrl',
            'hilangUrl',
            'resetUrl',
            'isPetugas',
            'laporUrl',
            'kategori',
            'petugas',
            'waPetugas'
        ));
    }

    private function formatWa(?string $hp): string
    {
        return $hp ? preg_replace('/^0/', '62', preg_replace('/\D/', '', $hp)) : '';
    }
}
