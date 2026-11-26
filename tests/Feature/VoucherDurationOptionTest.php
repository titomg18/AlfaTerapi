<?php

namespace Tests\Feature;

use App\Models\Kursi;
use App\Models\Pasien;
use App\Models\Role;
use App\Models\Timer;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherDurationOptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pegawai;

    private Pasien $pasien;

    private Timer $timer;

    private Kursi $kursi;

    protected function setUp(): void
    {
        parent::setUp();

        $roleAdmin = Role::create([
            'name' => 'admin',
            'label' => 'Admin',
        ]);

        $rolePegawai = Role::create([
            'name' => 'pegawai',
            'label' => 'Pegawai',
        ]);

        $this->admin = User::create([
            'name' => 'Admin Utama',
            'username' => 'admin_durasi',
            'password' => 'secret123',
            'role_id' => $roleAdmin->id,
        ]);

        $this->pegawai = User::create([
            'name' => 'Pegawai Klinik',
            'username' => 'pegawai_durasi',
            'password' => 'secret123',
            'role_id' => $rolePegawai->id,
        ]);

        $this->pasien = Pasien::create([
            'nama' => 'Dewi Lestari',
            'no_telepon' => '081298765432',
            'alamat' => 'Jl. Manyar Kertoarjo No. 12',
            'status' => 'disetujui',
        ]);

        $this->timer = Timer::create([
            'nama' => 'Terapi Rutin',
            'durasi_menit' => 30,
        ]);

        $this->kursi = Kursi::create(['no_kursi' => '3A']);
    }

    public function test_using_voucher_with_30_minutes_reduces_1_session(): void
    {
        $voucher = Voucher::jual($this->pasien, $this->timer, $this->admin);

        $response = $this->actingAs($this->admin)->post("/althe/admin/voucher/{$voucher->id}/pakai", [
            'kursi_id' => $this->kursi->id,
            'durasi_opsi' => 30,
        ]);

        $response->assertRedirect('/althe/admin/voucher');
        $response->assertSessionHas('success');

        $this->assertEquals(1, $voucher->fresh()->sesi_terpakai);
        $this->assertEquals(29, $voucher->fresh()->sisa_sesi);

        $sesiAktif = $this->kursi->fresh()->sesiAktif;
        $this->assertNotNull($sesiAktif);
        $this->assertEquals(1, $sesiAktif->nomor);
        // Selesai dalam ~30 menit
        $this->assertEquals(30, (int) round($sesiAktif->dimulai_pada->diffInMinutes($sesiAktif->selesai_pada)));
    }

    public function test_using_voucher_with_1_hour_reduces_2_sessions_and_sets_60_minute_timer(): void
    {
        $voucher = Voucher::jual($this->pasien, $this->timer, $this->pegawai);

        $response = $this->actingAs($this->pegawai)->post("/althe/pegawai/voucher/{$voucher->id}/pakai", [
            'kursi_id' => $this->kursi->id,
            'durasi_opsi' => 60,
        ]);

        $response->assertRedirect('/althe/pegawai/voucher');
        $response->assertSessionHas('success');

        // Mengurangi 2 sesi otomatis
        $this->assertEquals(2, $voucher->fresh()->sesi_terpakai);
        $this->assertEquals(28, $voucher->fresh()->sisa_sesi);

        // Kedua sesi tercatat (sesi 1 & sesi 2)
        $this->assertDatabaseHas('sesis', [
            'voucher_id' => $voucher->id,
            'nomor' => 1,
            'kursi_id' => $this->kursi->id,
        ]);
        $this->assertDatabaseHas('sesis', [
            'voucher_id' => $voucher->id,
            'nomor' => 2,
            'kursi_id' => $this->kursi->id,
        ]);

        // Timer di kursi disetel 60 menit
        $sesiAktif = $this->kursi->fresh()->sesiAktif;
        $this->assertNotNull($sesiAktif);
        $this->assertEquals(60, (int) round($sesiAktif->dimulai_pada->diffInMinutes($sesiAktif->selesai_pada)));
        $this->assertEquals('Sesi 1 & 2 (1 Jam)', $sesiAktif->label_sesi);
    }

    public function test_cannot_use_1_hour_if_only_1_session_remains(): void
    {
        $voucher = Voucher::jual($this->pasien, $this->timer, $this->admin);

        // Simulasikan 29 sesi sudah terpakai
        for ($i = 1; $i <= 29; $i++) {
            $voucher->sesis()->create([
                'pasien_id' => $this->pasien->id,
                'kursi_id' => $this->kursi->id,
                'user_id' => $this->admin->id,
                'nomor' => $i,
                'no_kursi' => '3A',
                'nama_pegawai' => 'Admin',
                'durasi_menit' => 30,
                'dimulai_pada' => now()->subHours(2),
                'selesai_pada' => now()->subHours(1),
            ]);
        }

        $this->assertEquals(1, $voucher->fresh()->sisa_sesi);

        // Coba pakai 1 jam (butuh 2 sesi)
        $response = $this->actingAs($this->admin)->post("/althe/admin/voucher/{$voucher->id}/pakai", [
            'kursi_id' => $this->kursi->id,
            'durasi_opsi' => 60,
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('tidak mencukupi untuk terapi 1 jam', session('error'));

        // Coba pakai 30 menit (butuh 1 sesi) berhasil
        $responseOk = $this->actingAs($this->admin)->post("/althe/admin/voucher/{$voucher->id}/pakai", [
            'kursi_id' => $this->kursi->id,
            'durasi_opsi' => 30,
        ]);

        $responseOk->assertSessionHas('success');
        $this->assertEquals(0, $voucher->fresh()->sisa_sesi);
        $this->assertEquals('habis', $voucher->fresh()->status);
    }
}
