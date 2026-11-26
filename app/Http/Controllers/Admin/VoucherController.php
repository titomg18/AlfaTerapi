<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\MenyiapkanDataVoucher;
use App\Http\Controllers\Controller;
use App\Http\Requests\JualVoucherRequest;
use App\Http\Requests\PakaiVoucherRequest;
use App\Models\Kursi;
use App\Models\Pasien;
use App\Models\Timer;
use App\Models\Voucher;
use DomainException;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    use MenyiapkanDataVoucher;

    // READ
    public function index(Request $request)
    {
        return view('admin.voucher', $this->dataVoucher($request));
    }

    // CREATE: pasien membeli paket voucher
    public function store(JualVoucherRequest $request)
    {
        $pasien = Pasien::findOrFail($request->validated('pasien_id'));

        if (! $pasien->isDisetujui()) {
            return back()->with('error', 'Voucher hanya dapat dibuat untuk pasien yang sudah disetujui (ACC).');
        }

        $timer = Timer::findOrFail($request->validated('timer_id'));

        $voucher = Voucher::jual($pasien, $timer, $request->user());

        return redirect()
            ->route('admin.voucher.index')
            ->with('success', 'Voucher '.$voucher->kode.' untuk '.$pasien->nama.' berhasil dibuat: '
                .$voucher->jumlah_sesi.' sesi, berlaku sampai '
                .$voucher->berlaku_sampai->locale('id')->translatedFormat('j F Y').'.');
    }

    // PAKAI: sesi dipakai di kursi kosong (pilihan 30 menit / 1 jam)
    public function pakai(PakaiVoucherRequest $request, Voucher $voucher)
    {
        $kursi = Kursi::findOrFail($request->validated('kursi_id'));
        $durasiMenit = (int) $request->input('durasi_opsi', 30);

        try {
            $sesi = $voucher->pakaiDi($kursi, $request->user(), $durasiMenit);
        } catch (DomainException $e) {
            return redirect()->route('admin.voucher.index')->with('error', $e->getMessage());
        }

        $pesan = $durasiMenit === 60
            ? 'Terapi 1 jam (sesi ke-'.($sesi->nomor - 1).' & ke-'.$sesi->nomor.', 2 sesi terpakai) untuk '.$voucher->pasien?->nama.' dimulai di kursi '.$kursi->no_kursi.'.'
            : 'Sesi ke-'.$sesi->nomor.' (30 menit, 1 sesi terpakai) untuk '.$voucher->pasien?->nama.' dimulai di kursi '.$kursi->no_kursi.'.';

        return redirect()
            ->route('admin.voucher.index')
            ->with('success', $pesan);
    }

    // Kartu kontrol terapi (siap cetak)
    public function kartu(Voucher $voucher)
    {
        $voucher->load(['pasien', 'sesis']);

        return view('voucher.kartu', ['voucher' => $voucher, 'prefix' => 'admin']);
    }

    // DELETE: hanya voucher yang belum pernah dipakai (hanya admin)
    public function destroy(Voucher $voucher)
    {
        if ($voucher->sesis()->exists()) {
            return redirect()
                ->route('admin.voucher.index')
                ->with('error', 'Voucher yang sudah pernah dipakai tidak bisa dihapus.');
        }

        $kode = $voucher->kode;
        $voucher->delete();

        return redirect()
            ->route('admin.voucher.index')
            ->with('success', 'Voucher '.$kode.' berhasil dihapus.');
    }
}
