<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Models\Core\User;
use Spatie\Permission\Models\Role;
use Modules\Indikator\Entities\Kategori;
use Modules\Indikator\Entities\Indikator;
use Modules\Indikator\Entities\Unit;
use Modules\Assessment\Entities\Periode;
use Modules\Assessment\Entities\Assessment;
use Modules\Assessment\Entities\Jawaban;
use Modules\Assessment\Services\LaporanExcelService;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ModelsAndExcelUnitTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function periode_mass_assignment_menyimpan_keterangan()
    {
        $user = User::create([
            'name'       => 'Admin',
            'username'   => 'admin_p',
            'email'      => 'admin_p@test.com',
            'password'   => Hash::make('password'),
            'role_aktif' => 'admin',
        ]);

        $periode = Periode::create([
            'tahun'       => 2026,
            'status'      => 'aktif',
            'dibuka_pada' => now(),
            'dibuka_oleh' => $user->id,
            'keterangan'  => 'Periode Assessment Poliwangi 2026',
        ]);

        $this->assertEquals('Periode Assessment Poliwangi 2026', $periode->fresh()->keterangan);
    }

    /** @test */
    public function relasi_jawaban_penjawab_berjalan_di_linux_case_sensitive()
    {
        $kategori = Kategori::create(['kode_kategori' => 'WR', 'nama_kategori' => 'Water', 'skor_maksimal' => 1100]);
        $unit     = Unit::create(['nama_unit' => 'Unit WR', 'kode_unit' => 'U-WR', 'kategori_id' => $kategori->id]);
        $user     = User::create([
            'name' => 'Penjawab WR', 'username' => 'penjawab_wr', 'email' => 'wr@test.com',
            'password' => Hash::make('password'), 'role_aktif' => 'koordinator', 'unit_id' => $unit->id,
        ]);
        $periode  = Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $user->id]);
        $ind      = Indikator::create([
            'kategori_id' => $kategori->id, 'kode_indikator' => 'WR1', 'pertanyaan' => 'Water conservation',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'angka', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);
        $ass = Assessment::create(['periode_id' => $periode->id, 'indikator_id' => $ind->id]);
        $jawaban = Jawaban::create([
            'assessment_id' => $ass->id, 'unit_id' => $unit->id, 'dijawab_oleh' => $user->id,
            'jawaban' => '100', 'skor_diperoleh' => 100,
        ]);

        $penjawab = $jawaban->penjawab;
        $this->assertInstanceOf(User::class, $penjawab);
        $this->assertEquals($user->id, $penjawab->id);
    }

    /** @test */
    public function user_hasRoleAktif_mencocokkan_nama_role_string()
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Admin Role', 'username' => 'admin_role', 'email' => 'admin_role@test.com',
            'password' => Hash::make('password'), 'role_aktif' => 'admin',
        ]);
        $user->assignRole('admin');

        $this->assertTrue($user->hasRoleAktif('admin'));
        $this->assertFalse($user->hasRoleAktif('koordinator'));
    }

    /** @test */
    public function excel_service_menghasilkan_file_valid_dan_menetralkan_formula_injection()
    {
        $kategori = Kategori::create(['kode_kategori' => 'WS', 'nama_kategori' => 'Waste', 'skor_maksimal' => 1700]);
        $unit     = Unit::create(['nama_unit' => 'Unit WS', 'kode_unit' => 'U-WS', 'kategori_id' => $kategori->id]);
        $user     = User::create([
            'name' => 'User WS', 'username' => 'user_ws', 'email' => 'ws@test.com',
            'password' => Hash::make('password'), 'role_aktif' => 'koordinator', 'unit_id' => $unit->id,
        ]);
        $periode = Periode::create(['tahun' => 2026, 'status' => 'aktif', 'dibuka_pada' => now(), 'dibuka_oleh' => $user->id]);
        $ind = Indikator::create([
            'kategori_id' => $kategori->id, 'kode_indikator' => 'WS1', 'pertanyaan' => '3R program',
            'poin_maksimal' => 200, 'tipe_jawaban' => 'isian', 'wajib_file' => false, 'status' => 'Aktif', 'urutan' => 1,
        ]);
        $ass = Assessment::create(['periode_id' => $periode->id, 'indikator_id' => $ind->id]);
        $jawaban = Jawaban::create([
            'assessment_id' => $ass->id, 'unit_id' => $unit->id, 'dijawab_oleh' => $user->id,
            'jawaban' => '=SUM(1+1)', 'skor_diperoleh' => 0,
        ]);

        $service = new LaporanExcelService();
        $response = $service->build($periode, $kategori, $unit, collect([$ind]), collect([$ind->id => $jawaban]));

        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();

        $tmpFile = tempnam(sys_get_temp_dir(), 'gm_xlsx_');
        file_put_contents($tmpFile, $binary);

        $spreadsheet = IOFactory::load($tmpFile);
        $sheet = $spreadsheet->getActiveSheet();
        $cellValue = (string) $sheet->getCell('C7')->getValue();
        unlink($tmpFile);

        // Formula injection payload should NOT remain an active formula starting with '='
        $this->assertStringStartsNotWith('=', $cellValue, 'Excel cell contains unescaped formula injection!');
    }
}
