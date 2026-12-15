<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\Core\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Modules\Indikator\Entities\Kategori;
use Modules\Indikator\Entities\Indikator;
use Modules\Indikator\Entities\OpsiJawaban;
use Modules\Indikator\Entities\Unit;
use Modules\Assessment\Entities\Periode;
use Modules\Assessment\Entities\Hasil;

class FullWorkflowE2ETest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $koordinator;
    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $koorRole  = Role::firstOrCreate(['name' => 'koordinator', 'guard_name' => 'web']);
        $pimpRole  = Role::firstOrCreate(['name' => 'pimpinan', 'guard_name' => 'web']);

        $perms = [
            'dashboard.index', 'logout.perform',
            'kategori.index', 'kategori.create', 'kategori.store', 'kategori.edit', 'kategori.update', 'kategori.destroy',
            'indikator.index', 'indikator.create', 'indikator.store', 'indikator.edit', 'indikator.update', 'indikator.destroy',
            'unit.index', 'unit.create', 'unit.store', 'unit.edit', 'unit.update', 'unit.destroy',
            'periode.index', 'periode.create', 'periode.store', 'periode.end',
            'assessment.index', 'assessment.create', 'assessment.store', 'assessment.reload-previous', 'assessment.export', 'assessment.bukti',
            'laporan.index', 'laporan.preview', 'laporan.download',
        ];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $adminRole->givePermissionTo($perms);
        $koorRole->givePermissionTo([
            'dashboard.index', 'logout.perform',
            'assessment.index', 'assessment.create', 'assessment.store', 'assessment.reload-previous', 'assessment.export', 'assessment.bukti',
            'laporan.index',
        ]);
        $pimpRole->givePermissionTo(['dashboard.index', 'logout.perform', 'laporan.index', 'laporan.preview', 'laporan.download', 'assessment.bukti']);

        $this->admin = User::create([
            'name' => 'BIC Admin', 'username' => 'e2e_admin', 'email' => 'e2e_admin@poliwangi.ac.id',
            'password' => Hash::make('Secret123!'), 'role_aktif' => 'admin',
        ]);
        $this->admin->assignRole($adminRole);

        $this->pimpinan = User::create([
            'name' => 'Direktur Poliwangi', 'username' => 'e2e_pimpinan', 'email' => 'e2e_pimpinan@poliwangi.ac.id',
            'password' => Hash::make('Secret123!'), 'role_aktif' => 'pimpinan',
        ]);
        $this->pimpinan->assignRole($pimpRole);
    }

    /** @test */
    public function alur_end_to_end_lengkap_dari_login_hingga_laporan_pdf_excel_dan_multi_periode()
    {
        Storage::fake('local');

        // 1. Admin login via form
        $this->post('/login', ['login' => 'e2e_admin', 'password' => 'Secret123!'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($this->admin);

        // 2. Admin membuat Kategori
        $this->post(route('kategori.store'), [
            'kode_kategori' => 'SI',
            'nama_kategori' => 'Setting and Infrastructure',
            'skor_maksimal' => 1100,
        ])->assertRedirect(route('kategori.index'));
        $kategori = Kategori::where('kode_kategori', 'SI')->firstOrFail();

        // 3. Admin membuat Unit untuk Kategori SI
        $this->post(route('unit.store'), [
            'nama_unit'   => 'Jurusan Bisnis dan Informatika',
            'kode_unit'   => 'JBI',
            'kategori_id' => $kategori->id,
        ])->assertRedirect(route('unit.index'));
        $unit = Unit::where('kode_unit', 'JBI')->firstOrFail();

        // Buat akun Koordinator terhubung ke Unit JBI
        $this->koordinator = User::create([
            'name' => 'Koordinator SI', 'username' => 'e2e_koor', 'email' => 'e2e_koor@poliwangi.ac.id',
            'password' => Hash::make('Secret123!'), 'role_aktif' => 'koordinator', 'unit_id' => $unit->id,
        ]);
        $this->koordinator->assignRole('koordinator');

        // 4. Admin membuat 2 Indikator (1 pilihan_ganda wajib_file, 1 angka)
        $this->post(route('indikator.store'), [
            'kategori_id'    => $kategori->id,
            'kode_indikator' => 'SI1',
            'pertanyaan'     => 'Ratio of open space area to total area',
            'poin_maksimal'  => 200,
            'tipe_jawaban'   => 'pilihan_ganda',
            'wajib_file'     => 1,
            'urutan'         => 1,
            'opsi_label'     => ['Belum ada', 'Sudah berjalan penuh'],
            'opsi_nilai'     => [0, 200],
        ])->assertRedirect(route('indikator.index'));

        $this->post(route('indikator.store'), [
            'kategori_id'    => $kategori->id,
            'kode_indikator' => 'SI2',
            'pertanyaan'     => 'Total area covered in forest vegetation',
            'poin_maksimal'  => 100,
            'tipe_jawaban'   => 'angka',
            'wajib_file'     => 0,
            'urutan'         => 2,
        ])->assertRedirect(route('indikator.index'));

        $ind1 = Indikator::where('kode_indikator', 'SI1')->firstOrFail();
        $ind2 = Indikator::where('kode_indikator', 'SI2')->firstOrFail();
        $opsiMax = OpsiJawaban::where('indikator_id', $ind1->id)->where('nilai_skor', 200)->firstOrFail();

        // 5. Admin memulai Periode 2025
        $this->post(route('periode.store'), [
            'tahun'      => 2025,
            'keterangan' => 'Assessment Tahun 2025',
        ])->assertRedirect(route('assessment.index'));
        $periode2025 = Periode::where('tahun', 2025)->firstOrFail();

        // Admin logout
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // 6. Koordinator login & membuka halaman assessment
        $this->post('/login', ['login' => 'e2e_koor', 'password' => 'Secret123!'])
            ->assertRedirect('/');
        $this->get(route('assessment.index'))->assertStatus(200);
        $this->get(route('assessment.create'))->assertStatus(200);

        // 7. Koordinator menyimpan draft sebagian
        $this->post(route('assessment.store'), [
            'kategori_id' => $kategori->id,
            'aksi'        => 'draft',
            'jawaban'     => [$ind2->id => 60],
        ])->assertRedirect();

        $this->assertDatabaseHas('hasil_assessment', [
            'periode_id' => $periode2025->id,
            'unit_id'    => $unit->id,
            'status'     => 'draft',
            'total_skor' => 60,
        ]);

        // 8. Koordinator submit lengkap dengan upload file bukti PDF
        $file = UploadedFile::fake()->create('bukti_si1_2025.pdf', 500, 'application/pdf');
        $submitResp = $this->post(route('assessment.store'), [
            'kategori_id' => $kategori->id,
            'aksi'        => 'submit',
            'jawaban'     => [
                $ind1->id => $opsiMax->id,
                $ind2->id => 80,
            ],
            'file' => [$ind1->id => $file],
        ]);
        $submitResp->assertSessionHasNoErrors();
        $submitResp->assertRedirect();

        $hasil2025 = Hasil::where('periode_id', $periode2025->id)->where('unit_id', $unit->id)->firstOrFail();
        $this->assertEquals('submitted', $hasil2025->status);
        $this->assertEquals(280, $hasil2025->total_skor);
        $this->assertEquals(300, $hasil2025->skor_maksimal);

        // 9. Koordinator tidak bisa mengubah setelah submit (403)
        $this->post(route('assessment.store'), [
            'kategori_id' => $kategori->id,
            'aksi'        => 'draft',
            'jawaban'     => [$ind2->id => 10],
        ])->assertStatus(403);

        // 10. Koordinator unduh laporan Excel
        $excelResp = $this->get(route('assessment.export', ['kategori' => $kategori->id]));
        $excelResp->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $excelResp->headers->get('content-type')
        );

        $this->post('/logout');

        // 11. Pimpinan login & melihat laporan web, preview PDF, download PDF
        $this->post('/login', ['login' => 'e2e_pimpinan', 'password' => 'Secret123!']);
        $this->get(route('laporan.index', ['periode' => $periode2025->id]))
            ->assertStatus(200)
            ->assertSee('280');
        $this->get(route('laporan.preview', ['periode' => $periode2025->id]))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('laporan.download', ['periode' => $periode2025->id]))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');

        $this->post('/logout');

        // 12. Admin menutup periode 2025 & membuka periode 2026
        $this->actingAs($this->admin)->patch(route('periode.end', $periode2025->id))
            ->assertRedirect(route('assessment.index'));
        $this->assertEquals('ditutup', $periode2025->fresh()->status);

        $this->actingAs($this->admin)->post(route('periode.store'), [
            'tahun' => 2026,
        ])->assertRedirect(route('assessment.index'));

        // 13. Koordinator reload jawaban dari periode 2025 ke 2026
        $reloadResp = $this->actingAs($this->koordinator)->get(
            route('assessment.reload-previous', ['kategori' => $kategori->id])
        );
        $reloadResp->assertRedirect(route('assessment.create', ['kategori' => $kategori->id]));
        $reloadResp->assertSessionHas('reload_jawaban_data');
    }
}
