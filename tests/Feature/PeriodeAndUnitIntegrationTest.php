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
use Modules\Indikator\Entities\Unit;
use Modules\Assessment\Entities\Periode;

class PeriodeAndUnitIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        foreach ([
            'periode.index', 'periode.create', 'periode.store', 'periode.end',
            'unit.index', 'unit.create', 'unit.store', 'unit.edit', 'unit.update', 'unit.destroy',
            'assessment.index', 'dashboard.index',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $this->admin = User::create([
            'name'       => 'Admin BIC',
            'username'   => 'admin_bic',
            'email'      => 'admin_bic@poliwangi.ac.id',
            'password'   => Hash::make('password123'),
            'role_aktif' => 'admin',
        ]);
        $this->admin->assignRole($role);
    }

    /** @test */
    public function admin_dapat_memulai_periode_baru_dan_membuat_baris_assessment()
    {
        $kat = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        $ind = Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI1', 'pertanyaan' => 'Test Q1',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'angka', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);

        $response = $this->actingAs($this->admin)->post(route('periode.store'), [
            'tahun'      => 2026,
            'keterangan' => 'Periode 2026',
        ]);

        $response->assertRedirect(route('assessment.index'));
        $this->assertDatabaseHas('periode_assessment', [
            'tahun'  => 2026,
            'status' => 'aktif',
        ]);
        $this->assertDatabaseHas('assessment', [
            'indikator_id' => $ind->id,
        ]);
    }

    /** @test */
    public function tidak_boleh_memulai_periode_baru_saat_masih_ada_periode_aktif()
    {
        $kat = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        Indikator::create([
            'kategori_id' => $kat->id, 'kode_indikator' => 'SI1', 'pertanyaan' => 'Test Q1',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'angka', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);

        Periode::create(['tahun' => 2025, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);

        $response = $this->actingAs($this->admin)->post(route('periode.store'), [
            'tahun' => 2026,
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('periode_assessment', ['tahun' => 2026]);
    }

    /** @test */
    public function tidak_boleh_memulai_periode_jika_belum_ada_indikator_aktif()
    {
        $response = $this->actingAs($this->admin)->post(route('periode.store'), [
            'tahun' => 2026,
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('periode_assessment', ['tahun' => 2026]);
    }

    /** @test */
    public function admin_dapat_menutup_periode_aktif()
    {
        $periode = Periode::create([
            'tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->patch(route('periode.end', $periode->id));

        $response->assertRedirect(route('assessment.index'));
        $this->assertDatabaseHas('periode_assessment', [
            'id'           => $periode->id,
            'status'       => 'ditutup',
            'ditutup_oleh' => $this->admin->id,
        ]);
    }

    /** @test */
    public function crud_unit_berfungsi_lengkap()
    {
        $kat = Kategori::create(['kode_kategori' => 'EC', 'nama_kategori' => 'Energy', 'skor_maksimal' => 2000]);

        // Index
        $this->actingAs($this->admin)->get(route('unit.index'))->assertStatus(200);

        // Store
        $resStore = $this->actingAs($this->admin)->post(route('unit.store'), [
            'nama_unit'   => 'Jurusan Teknik Mesin',
            'kode_unit'   => 'JTM',
            'kategori_id' => $kat->id,
        ]);
        $resStore->assertRedirect(route('unit.index'));
        $this->assertDatabaseHas('unit', ['kode_unit' => 'JTM', 'kategori_id' => $kat->id]);

        $unit = Unit::where('kode_unit', 'JTM')->first();

        // Duplicate kode_unit rejected
        $resDup = $this->actingAs($this->admin)->post(route('unit.store'), [
            'nama_unit'   => 'Duplicate Unit',
            'kode_unit'   => 'JTM',
            'kategori_id' => $kat->id,
        ]);
        $resDup->assertSessionHasErrors('kode_unit');

        // Update
        $resUpd = $this->actingAs($this->admin)->put(route('unit.update', $unit->id), [
            'nama_unit'   => 'Jurusan Teknik Mesin Updated',
            'kode_unit'   => 'JTM-NEW',
            'kategori_id' => $kat->id,
        ]);
        $resUpd->assertRedirect(route('unit.index'));
        $this->assertDatabaseHas('unit', ['id' => $unit->id, 'kode_unit' => 'JTM-NEW']);

        // Delete
        $resDel = $this->actingAs($this->admin)->delete(route('unit.destroy', $unit->id));
        $resDel->assertRedirect(route('unit.index'));
        $this->assertDatabaseMissing('unit', ['id' => $unit->id]);
    }
}
