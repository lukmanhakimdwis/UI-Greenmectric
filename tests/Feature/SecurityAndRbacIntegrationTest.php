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
use Modules\Assessment\Entities\Assessment;
use Modules\Assessment\Entities\Jawaban;

class SecurityAndRbacIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $koordinator;
    private User $pimpinan;
    private Kategori $kategori;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $koorRole  = Role::firstOrCreate(['name' => 'koordinator', 'guard_name' => 'web']);
        $pimpRole  = Role::firstOrCreate(['name' => 'pimpinan', 'guard_name' => 'web']);

        $allPerms = [
            'dashboard.index', 'users.index', 'users.editprofile', 'users.updateprofile',
            'beralih.peran', 'kategori.index', 'indikator.index', 'unit.index',
            'periode.store', 'logged-activity.list', 'logged-in-devices.logoutSpecific',
            'assessment.index', 'assessment.create', 'assessment.store', 'assessment.bukti',
            'laporan.index', 'laporan.preview', 'laporan.download', 'logout.perform',
        ];
        foreach ($allPerms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $adminRole->givePermissionTo($allPerms);
        $koorRole->givePermissionTo([
            'dashboard.index', 'users.editprofile', 'users.updateprofile', 'beralih.peran',
            'logged-activity.list', 'assessment.index', 'assessment.create', 'assessment.store',
            'assessment.bukti', 'laporan.index', 'logout.perform',
        ]);
        $pimpRole->givePermissionTo(['dashboard.index', 'laporan.index', 'laporan.preview', 'laporan.download', 'assessment.bukti', 'logout.perform']);

        $this->kategori = Kategori::create(['kode_kategori' => 'SI', 'nama_kategori' => 'Setting', 'skor_maksimal' => 1100]);
        $this->unit     = Unit::create(['nama_unit' => 'Unit SI', 'kode_unit' => 'U-SI', 'kategori_id' => $this->kategori->id]);

        $this->admin = User::create([
            'name' => 'Super Admin', 'username' => 'superadmin', 'email' => 'super@poliwangi.ac.id',
            'password' => Hash::make('AdminSecret123!'), 'role_aktif' => 'admin',
        ]);
        $this->admin->assignRole($adminRole);

        $this->koordinator = User::create([
            'name' => 'Koordinator', 'username' => 'koordinator1', 'email' => 'koor@poliwangi.ac.id',
            'password' => Hash::make('KoorSecret123!'), 'role_aktif' => 'koordinator', 'unit_id' => $this->unit->id,
        ]);
        $this->koordinator->assignRole($koorRole);

        $this->pimpinan = User::create([
            'name' => 'Pimpinan', 'username' => 'pimpinan1', 'email' => 'pimp@poliwangi.ac.id',
            'password' => Hash::make('PimpSecret123!'), 'role_aktif' => 'pimpinan',
        ]);
        $this->pimpinan->assignRole($pimpRole);
    }

    /** @test */
    public function guest_diarahkan_ke_login_pada_semua_route_terproteksi()
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/Assessment')->assertRedirect('/login');
        $this->get('/Laporan')->assertRedirect('/login');
        $this->get('/kategori')->assertRedirect('/login');
        $this->get('/indikator')->assertRedirect('/login');
        $this->get('/users')->assertRedirect('/login');
    }

    /** @test */
    public function koordinator_ditolak_mengakses_route_admin()
    {
        $this->actingAs($this->koordinator)->get('/kategori')->assertStatus(302); // Handler redirects UnauthorizedException
        $this->actingAs($this->koordinator)->get('/users')->assertStatus(302);
        $this->actingAs($this->koordinator)->post(route('periode.store'), ['tahun' => 2026])->assertStatus(302);
    }

    /** @test */
    public function security_idor_updateProfile_tidak_boleh_mengubah_password_user_lain()
    {
        $oldAdminHash = $this->admin->password;

        // Koordinator tries to overwrite Admin's password via PATCH /users/{admin->id}/updateprofile
        $response = $this->actingAs($this->koordinator)->patch(
            route('users.updateprofile', $this->admin->id),
            [
                'name'     => $this->admin->name,
                'email'    => 'admin_takeover@gmail.com',
                'username' => $this->admin->username,
                'password' => 'HackedByKoor123!',
            ]
        );

        $this->admin->refresh();
        $this->assertEquals(
            $oldAdminHash,
            $this->admin->password,
            'CRITICAL IDOR: Koordinator berhasil mengubah password akun Admin melalui updateProfile!'
        );
    }

    /** @test */
    public function security_switch_role_tidak_boleh_eskalasi_ke_role_yang_tidak_dimiliki()
    {
        // Koordinator does NOT have 'admin' role, attempts POST /peran with role=admin
        $this->actingAs($this->koordinator)->post(route('beralih.peran'), [
            'role' => 'admin',
        ]);

        $this->koordinator->refresh();
        $this->assertNotEquals(
            'admin',
            $this->koordinator->role_aktif,
            'HIGH PRIVILEGE ESCALATION: Koordinator berhasil mengubah role_aktif menjadi admin tanpa memiliki role admin!'
        );
    }

    /** @test */
    public function security_bypass_wajib_file_dengan_carry_file_palsu_harus_ditolak()
    {
        $ind = Indikator::create([
            'kategori_id' => $this->kategori->id, 'kode_indikator' => 'SI_WJB', 'pertanyaan' => 'Wajib bukti',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'angka', 'wajib_file' => true, 'status' => 'Aktif', 'urutan' => 1,
        ]);

        Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);

        $response = $this->actingAs($this->koordinator)->post(route('assessment.store'), [
            'kategori_id'     => $this->kategori->id,
            'aksi'            => 'submit',
            'jawaban'         => [$ind->id => 200],
            'carry_file'      => [$ind->id => 'assessment/999/999/fake_bypass.pdf'],
            'carry_file_nama' => [$ind->id => 'fake.pdf'],
        ]);

        $this->assertDatabaseMissing('jawaban_assessment', [
            'path_file' => 'assessment/999/999/fake_bypass.pdf',
        ]);
    }

    /** @test */
    public function security_bukti_periode_lama_tidak_boleh_bypass_wajib_file_periode_baru()
    {
        $ind = Indikator::create([
            'kategori_id' => $this->kategori->id, 'kode_indikator' => 'SI_CROSS', 'pertanyaan' => 'Wajib bukti baru',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'angka', 'wajib_file' => true, 'status' => 'Aktif', 'urutan' => 1,
        ]);

        $periode2025 = Periode::create([
            'tahun' => 2025, 'status' => 'ditutup', 'dibuka_pada' => now()->subYear(),
            'ditutup_pada' => now()->subMonths(6), 'dibuka_oleh' => $this->admin->id, 'ditutup_oleh' => $this->admin->id,
        ]);
        $ass2025 = Assessment::create(['periode_id' => $periode2025->id, 'indikator_id' => $ind->id]);
        Jawaban::create([
            'assessment_id' => $ass2025->id, 'unit_id' => $this->unit->id, 'dijawab_oleh' => $this->koordinator->id,
            'jawaban' => '100', 'skor_diperoleh' => 100, 'link_bukti' => 'https://example.com/old2025',
        ]);

        $periode2026 = Periode::create([
            'tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id,
        ]);

        // Submit 2026 WITHOUT file or link
        $response = $this->actingAs($this->koordinator)->post(route('assessment.store'), [
            'kategori_id' => $this->kategori->id,
            'aksi'        => 'submit',
            'jawaban'     => [$ind->id => 150],
        ]);

        $response->assertSessionHasErrors('file.' . $ind->id);
    }

    /** @test */
    public function security_link_bukti_javascript_uri_harus_ditolak()
    {
        $ind = Indikator::create([
            'kategori_id' => $this->kategori->id, 'kode_indikator' => 'SI_XSS', 'pertanyaan' => 'Link bukti',
            'poin_maksimal' => 100, 'tipe_jawaban' => 'angka', 'wajib_file' => true, 'status' => 'Aktif', 'urutan' => 1,
        ]);

        Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $this->admin->id]);

        $response = $this->actingAs($this->koordinator)->post(route('assessment.store'), [
            'kategori_id' => $this->kategori->id,
            'aksi'        => 'submit',
            'jawaban'     => [$ind->id => 100],
            'link'        => [$ind->id => 'javascript://comment%0aalert(1)'],
        ]);

        $response->assertSessionHasErrors('link.' . $ind->id);
    }

    /** @test */
    public function halaman_edit_profile_tidak_crash_route_home_index()
    {
        $response = $this->actingAs($this->koordinator)->get(route('users.editprofile'));
        $response->assertStatus(200);
    }

    /** @test */
    public function pimpinan_ditolak_mengakses_assessment_store_via_rbac()
    {
        $response = $this->actingAs($this->pimpinan)->post(route('assessment.store'), [
            'aksi' => 'draft',
        ]);
        $response->assertStatus(302);
    }

    /** @test */
    public function security_headers_terpasang_dan_logout_harus_post()
    {
        $resp = $this->get('/login');
        $resp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $resp->assertHeader('X-Content-Type-Options', 'nosniff');
        $resp->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // GET /logout harus ditolak (405 Method Not Allowed) untuk mencegah CSRF logout
        $this->actingAs($this->koordinator)->get('/logout')->assertStatus(405);
        $this->actingAs($this->koordinator)->post('/logout')->assertRedirect('/login');
    }
}
