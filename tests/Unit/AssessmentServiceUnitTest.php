<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Models\Core\User;
use Modules\Indikator\Entities\Kategori;
use Modules\Indikator\Entities\Indikator;
use Modules\Indikator\Entities\OpsiJawaban;
use Modules\Indikator\Entities\Unit;
use Modules\Assessment\Entities\Periode;
use Modules\Assessment\Entities\Assessment;
use Modules\Assessment\Entities\Jawaban;
use Modules\Assessment\Entities\Hasil;
use Modules\Assessment\Services\AssessmentService;

class AssessmentServiceUnitTest extends TestCase
{
    use RefreshDatabase;

    private AssessmentService $service;
    private User $user;
    private Kategori $kategori;
    private Unit $unit;
    private Periode $periode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AssessmentService();

        $this->kategori = Kategori::create([
            'kode_kategori' => 'SI',
            'nama_kategori' => 'Setting and Infrastructure',
            'skor_maksimal' => 1100,
        ]);

        $this->unit = Unit::create([
            'nama_unit'   => 'Unit SI',
            'kode_unit'   => 'U-SI',
            'kategori_id' => $this->kategori->id,
        ]);

        $this->user = User::create([
            'name'       => 'Koordinator SI',
            'username'   => 'koor_si',
            'email'      => 'koor_si@poliwangi.ac.id',
            'password'   => Hash::make('password123'),
            'role_aktif' => 'koordinator',
            'unit_id'    => $this->unit->id,
        ]);

        $this->periode = Periode::create([
            'tahun'       => 2026,
            'status'      => 'aktif',
            'dibuka_pada' => now(),
            'dibuka_oleh' => $this->user->id,
        ]);
    }

    /** @test */
    public function skor_pilihan_ganda_angka_dan_isian_dihitung_benar()
    {
        $indPG = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI1',
            'pertanyaan'    => 'Open space ratio',
            'poin_maksimal' => 200,
            'tipe_jawaban'  => 'pilihan_ganda',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 1,
        ]);

        $opsi = OpsiJawaban::create([
            'indikator_id' => $indPG->id,
            'label'        => 'Sudah berjalan penuh',
            'nilai_skor'   => 150,
            'urutan'       => 1,
        ]);

        $indAngka = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI2',
            'pertanyaan'    => 'Total area (capped)',
            'poin_maksimal' => 100,
            'tipe_jawaban'  => 'angka',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 2,
        ]);

        $indIsian = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI3',
            'pertanyaan'    => 'Catatan tambahan',
            'poin_maksimal' => 0,
            'tipe_jawaban'  => 'isian',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 3,
        ]);

        $kategoriFresh = Kategori::with('indikators.opsiJawaban')->find($this->kategori->id);

        $this->service->hitungDanSimpan(
            $this->periode,
            $kategoriFresh,
            [
                $indPG->id    => $opsi->id,
                $indAngka->id => 999, // exceeds poin_maksimal (100), should cap at 100
                $indIsian->id => 'Deskripsi kampus hijau',
            ],
            $this->user->id,
            $this->unit->id,
            [],
            [],
            'submitted'
        );

        $hasil = Hasil::where('periode_id', $this->periode->id)
            ->where('unit_id', $this->unit->id)
            ->first();

        $this->assertNotNull($hasil);
        $this->assertEquals(250, $hasil->total_skor);
        $this->assertEquals(300, $hasil->skor_maksimal);
        $this->assertEquals(83.33, (float) $hasil->persentase);
        $this->assertEquals('submitted', $hasil->status);
    }

    /** @test */
    public function skor_angka_negatif_tidak_boleh_menghasilkan_skor_negatif()
    {
        $indAngka = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI_NEG',
            'pertanyaan'    => 'Numeric indicator',
            'poin_maksimal' => 100,
            'tipe_jawaban'  => 'angka',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 1,
        ]);

        $kategoriFresh = Kategori::with('indikators.opsiJawaban')->find($this->kategori->id);

        $this->service->hitungDanSimpan(
            $this->periode,
            $kategoriFresh,
            [$indAngka->id => -50],
            $this->user->id,
            $this->unit->id,
            [],
            [],
            'draft'
        );

        $jawaban = Jawaban::where('unit_id', $this->unit->id)->first();
        $this->assertGreaterThanOrEqual(0, $jawaban->skor_diperoleh, 'Skor angka negatif tidak boleh menghasilkan skor_diperoleh < 0');
    }

    /** @test */
    public function status_submitted_tidak_boleh_turun_kembali_ke_draft()
    {
        $ind = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI_LOCK',
            'pertanyaan'    => 'Test lock',
            'poin_maksimal' => 100,
            'tipe_jawaban'  => 'angka',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 1,
        ]);

        $kategoriFresh = Kategori::with('indikators.opsiJawaban')->find($this->kategori->id);

        $this->service->hitungDanSimpan($this->periode, $kategoriFresh, [$ind->id => 80], $this->user->id, $this->unit->id, [], [], 'submitted');
        $this->service->hitungDanSimpan($this->periode, $kategoriFresh, [$ind->id => 40], $this->user->id, $this->unit->id, [], [], 'draft');

        $hasil = Hasil::where('periode_id', $this->periode->id)->where('unit_id', $this->unit->id)->first();
        $this->assertEquals('submitted', $hasil->status);
    }

    /** @test */
    public function ambil_jawaban_sebelumnya_mencocokkan_berdasarkan_kode_indikator_dan_label_snapshot()
    {
        $periodeLama = Periode::create([
            'tahun'        => 2025,
            'status'       => 'ditutup',
            'dibuka_pada'  => now()->subYear(),
            'ditutup_pada' => now()->subMonths(6),
            'dibuka_oleh'  => $this->user->id,
            'ditutup_oleh' => $this->user->id,
        ]);

        $indLama = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI1',
            'pertanyaan'    => 'Versi 2025',
            'poin_maksimal' => 200,
            'tipe_jawaban'  => 'pilihan_ganda',
            'wajib_file'    => false,
            'status'        => 'Nonaktif',
            'urutan'        => 1,
        ]);

        $opsiLama = OpsiJawaban::create([
            'indikator_id' => $indLama->id,
            'label'        => 'Sudah berjalan penuh',
            'nilai_skor'   => 200,
            'urutan'       => 1,
        ]);

        $assLama = Assessment::create([
            'periode_id'   => $periodeLama->id,
            'indikator_id' => $indLama->id,
        ]);

        Jawaban::create([
            'assessment_id'           => $assLama->id,
            'unit_id'                 => $this->unit->id,
            'dijawab_oleh'            => $this->user->id,
            'jawaban'                 => (string) $opsiLama->id,
            'skor_diperoleh'          => 200,
            'kode_indikator_snapshot' => 'SI1',
            'pertanyaan_snapshot'     => 'Versi 2025',
            'tipe_jawaban_snapshot'   => 'pilihan_ganda',
            'poin_maksimal_snapshot'  => 200,
            'opsi_label_snapshot'     => 'Sudah berjalan penuh',
            'link_bukti'              => 'https://example.com/bukti2025',
        ]);

        // Indikator versi baru 2026 dengan kode sama (SI1) dan opsi baru berlabel sama
        $indBaru = Indikator::create([
            'kategori_id'   => $this->kategori->id,
            'kode_indikator'=> 'SI1',
            'pertanyaan'    => 'Versi 2026',
            'poin_maksimal' => 200,
            'tipe_jawaban'  => 'pilihan_ganda',
            'wajib_file'    => false,
            'status'        => 'Aktif',
            'urutan'        => 1,
        ]);

        $opsiBaru = OpsiJawaban::create([
            'indikator_id' => $indBaru->id,
            'label'        => 'Sudah berjalan penuh',
            'nilai_skor'   => 200,
            'urutan'       => 1,
        ]);

        $kategoriFresh = Kategori::with(['indikators' => function ($q) {
            $q->where('status', 'Aktif')->with('opsiJawaban');
        }])->find($this->kategori->id);

        $reload = $this->service->ambilJawabanSebelumnya($kategoriFresh, $this->unit);

        $this->assertEquals(2025, $reload['tahun']);
        $this->assertArrayHasKey($indBaru->id, $reload['data']);
        $this->assertEquals($opsiBaru->id, $reload['data'][$indBaru->id]['jawaban']);
        $this->assertEquals('https://example.com/bukti2025', $reload['data'][$indBaru->id]['link_bukti']);
    }
}
