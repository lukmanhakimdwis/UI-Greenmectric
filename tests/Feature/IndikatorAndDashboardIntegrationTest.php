<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Models\Core\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Modules\Indikator\Entities\Kategori;
use Modules\Indikator\Entities\Indikator;
use Modules\Indikator\Entities\OpsiJawaban;
use Modules\Indikator\Entities\Unit;
use Modules\Assessment\Entities\Periode;
use Modules\Assessment\Entities\Assessment;
use Modules\Assessment\Entities\Jawaban;

class IndikatorAndDashboardIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        foreach ([
            'dashboard.index',
            'indikator.index', 'indikator.create', 'indikator.store', 'indikator.edit', 'indikator.update', 'indikator.destroy',
            'assessment.index', 'assessment.create', 'assessment.store',
            'laporan.index', 'laporan.preview', 'laporan.download',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $this->admin = User::create([
            'name' => 'Admin', 'username' => 'admin_ind', 'email' => 'admin_ind@test.com',
            'password' => Hash::make('password123'), 'role_aktif' => 'admin',
        ]);
        $this->admin->assignRole($role);
    }

    /** @test */
    public function halaman_indikator_index_dapat_diakses_di_linux()
    {
        $response = $this->actingAs($this->admin)->get(route('indikator.index'));
        $response->assertStatus(200);
    }

    /** @test */
    public function tambah_indikator_pilihan_ganda_gagal_nilai_opsi_melebihi_maksimal_tidak_meninggalkan_orphan()
    {
        $kat = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);

        $response = $this->actingAs($this->admin)->post(route('indikator.store'), [
            'kategori_id'    => $kat->id,
            'kode_indikator' => 'SI_ORPHAN',
            'pertanyaan'     => 'Pertanyaan uji transaksi',
            'poin_maksimal'  => 100,
            'tipe_jawaban'   => 'pilihan_ganda',
            'urutan'         => 1,
            'opsi_label'     => ['Opsi A', 'Opsi B'],
            'opsi_nilai'     => [50, 250], // 250 > 100!
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('indikator', ['kode_indikator' => 'SI_ORPHAN']);
    }

    /** @test */
    public function indikator_nonaktif_tidak_ikut_divalidasi_saat_submit_assessment()
    {
        $kat  = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        $unit = Unit::create(['nama_unit' => 'Unit SI', 'kode_unit' => 'USI', 'kategori_id' => $kat->id]);
        $koorRole = Role::firstOrCreate(['name' => 'koordinator', 'guard_name' => 'web']);
        $koorRole->givePermissionTo('assessment.store');
        $koor = User::create([
            'name' => 'Koor', 'username' => 'koor_na', 'email' => 'koor_na@test.com',
            'password' => Hash::make('password123'), 'role_aktif' => 'koordinator', 'unit_id' => $unit->id,
        ]);
        $koor->assignRole($koorRole);

        $indAktif = Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI1', 'pertanyaan' => 'Aktif',
            'poin_maksimal' => 100, 'tipe_jawaban' => 'angka', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);
        Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI_OLD', 'pertanyaan' => 'Sudah Nonaktif',
            'poin_maksimal' => 100, 'tipe_jawaban' => 'angka', 'wajib_file' => true, 'status' => 'Nonaktif', 'urutan' => 2,
        ]);

        Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);

        // Submit hanya mengisi indikator aktif (SI_OLD nonaktif tidak diisi)
        $response = $this->actingAs($koor)->post(route('assessment.store'), [
            'kategori_id' => $kat->id,
            'aksi'        => 'submit',
            'jawaban'     => [$indAktif->id => 80],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hasil_assessment', [
            'unit_id'    => $unit->id,
            'status'     => 'submitted',
            'total_skor' => 80,
        ]);
    }

    /** @test */
    public function dashboard_dapat_diakses_dengan_riwayat_aktivitas_di_linux()
    {
        $kat  = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        $unit = Unit::create(['nama_unit' => 'Unit SI', 'kode_unit' => 'USI2', 'kategori_id' => $kat->id]);
        $periode = Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);
        $ind = Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI1', 'pertanyaan' => 'Q1',
            'poin_maksimal' => 100, 'tipe_jawaban' => 'angka', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);
        $ass = Assessment::create(['periode_id' => $periode->id, 'indikator_id' => $ind->id]);
        Jawaban::create([
            'assessment_id' => $ass->id, 'unit_id' => $unit->id, 'dijawab_oleh' => $this->admin->id,
            'jawaban' => '80', 'skor_diperoleh' => 80,
        ]);

        $response = $this->actingAs($this->admin)->get(route('dashboard.index'));
        $response->assertStatus(200);
    }

    /** @test */
    public function laporan_tidak_crash_saat_belum_ada_periode_sama_sekali()
    {
        $response = $this->actingAs($this->admin)->get(route('laporan.index'));
        $response->assertStatus(200);
    }

    /** @test */
    public function laporan_tidak_division_by_zero_saat_poin_maksimal_nol()
    {
        $kat  = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        $unit = Unit::create(['nama_unit' => 'Unit SI', 'kode_unit' => 'USI3', 'kategori_id' => $kat->id]);
        $periode = Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);
        $ind = Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI_ZERO', 'pertanyaan' => 'Isian 0 poin',
            'poin_maksimal' => 0, 'tipe_jawaban' => 'isian', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);
        $ass = Assessment::create(['periode_id' => $periode->id, 'indikator_id' => $ind->id]);
        Jawaban::create([
            'assessment_id' => $ass->id, 'unit_id' => $unit->id, 'dijawab_oleh' => $this->admin->id,
            'jawaban' => 'Catatan', 'skor_diperoleh' => 0,
        ]);

        $response = $this->actingAs($this->admin)->get(route('laporan.index', ['periode' => $periode->id]));
        $response->assertStatus(200);
    }
}
