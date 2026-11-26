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

class VoucherSimultaneousUsageTest extends TestCase
{
    use RefreshDatabase;

    private User $pegawai;

    private User $admin;

    private Pasien $pasien;

    private Timer $timer;

    private Kursi $kursi1;

    private Kursi $kursi2;

    private Voucher $voucher;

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
            'username' => 'admin_test',
            'password' => 'secret123',
            'role_id' => $roleAdmin->id,
        ]);

        $this->pegawai = User::create([
            'name' => 'Pegawai Terapi',
            'username' => 'pegawai_test',
            'password' => 'secret123',
            'role_id' => $rolePegawai->id,
        ]);

        $this->pasien = Pasien::create([
            'nama' => 'Budi Santoso',
            'no_telepon' => '081234567890',
            'alamat' => 'Jl. Kertajaya No. 10',
            'status' => 'disetujui',
        ]);

        $this->timer = Timer::create([
            'nama' => 'Terapi Standar',
            'durasi_menit' => 30,
        ]);

        $this->kursi1 = Kursi::create(['no_kursi' => '1A']);
        $this->kursi2 = Kursi::create(['no_kursi' => '1B']);

        $this->voucher = Voucher::jual($this->pasien, $this->timer, $this->admin);
    }

    public function test_voucher_can_be_used_on_multiple_chairs_simultaneously(): void
    {
        // 1. Pakai sesi pertama di Kursi 1A oleh Pegawai
        $response1 = $this->actingAs($this->pegawai)->post("/althe/pegawai/voucher/{$this->voucher->id}/pakai", [
            'kursi_id' => $this->kursi1->id,
        ]);
        $response1->assertRedirect();
        $response1->assertSessionHas('success');

        // Pastikan Kursi 1A sedang dipakai dan sesi aktif
        $this->assertTrue($this->kursi1->fresh()->sedangDipakai());
        $this->assertEquals(1, $this->voucher->fresh()->sesi_terpakai);
        $this->assertEquals(29, $this->voucher->fresh()->sisa_sesi);

        // 2. Pada waktu yang sama (Kursi 1A masih berjalan), pakai sesi kedua di Kursi 1B
        $response2 = $this->actingAs($this->pegawai)->post("/althe/pegawai/voucher/{$this->voucher->id}/pakai", [
            'kursi_id' => $this->kursi2->id,
        ]);
        $response2->assertRedirect();
        $response2->assertSessionHas('success');

        // Pastikan Kursi 1B juga sedang dipakai secara bersamaan
        $this->assertTrue($this->kursi2->fresh()->sedangDipakai());
        $this->assertEquals(2, $this->voucher->fresh()->sesi_terpakai);
        $this->assertEquals(28, $this->voucher->fresh()->sisa_sesi);

        // Pastikan kedua sesi tercatat dengan nomor sesi dan kursi yang sesuai
        $this->assertDatabaseHas('sesis', [
            'voucher_id' => $this->voucher->id,
            'kursi_id' => $this->kursi1->id,
            'nomor' => 1,
            'no_kursi' => '1A',
        ]);
        $this->assertDatabaseHas('sesis', [
            'voucher_id' => $this->voucher->id,
            'kursi_id' => $this->kursi2->id,
            'nomor' => 2,
            'no_kursi' => '1B',
        ]);
    }

    public function test_cannot_use_the_same_occupied_chair_simultaneously(): void
    {
        // Pakai sesi di Kursi 1A
        $this->actingAs($this->admin)->post("/althe/admin/voucher/{$this->voucher->id}/pakai", [
            'kursi_id' => $this->kursi1->id,
        ]);

        // Coba pakai Kursi 1A lagi yang masih aktif
        $response = $this->actingAs($this->admin)->post("/althe/admin/voucher/{$this->voucher->id}/pakai", [
            'kursi_id' => $this->kursi1->id,
        ]);

        $response->assertSessionHas('error', 'Kursi 1A sedang dipakai. Pilih kursi lain.');
    }
}
