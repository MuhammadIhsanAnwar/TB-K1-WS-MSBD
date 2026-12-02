<?php

namespace Tests\Feature;

use App\Support\Katalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\TestCase;

class RencanaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'services.routing.osrm_url' => 'https://osrm.test',
            'services.supabase.transaksi.url' => 'https://transaksi.test',
            'services.supabase.transaksi.secret_key' => 'test-secret',
        ]);
        Katalog::forgetCache();
        (new ReflectionProperty(Katalog::class, 'entities'))->setValue(null, [
            'awal' => $this->tempat('awal', 3.5900, 98.6700),
            'tujuan-satu' => $this->tempat('tujuan-satu', 3.5904, 98.6700),
            'tujuan-dua' => $this->tempat('tujuan-dua', 3.5910, 98.6700),
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/rest/v1/rencana?')
                && str_contains($request->url(), 'id_pengguna=eq.7')) {
                return Http::response([[
                    'id_rencana' => 9,
                    'kode' => 'mdn-abcd',
                    'id_pengguna' => 7,
                    'judul' => 'Rute museum',
                    'durasi_jam' => 4,
                    'tempat_mulai_slug' => 'awal',
                    'created_at' => '2026-11-15T10:00:00Z',
                ]]);
            }
            if (str_contains($request->url(), '/rest/v1/rencana_minat?')) {
                return Http::response([['id_rencana' => 9, 'kode_kategori' => 'sejarah']]);
            }
            if (str_contains($request->url(), '/rest/v1/rencana_moda?')) {
                return Http::response([['id_rencana' => 9, 'moda' => 'motor']]);
            }
            if (str_contains($request->url(), '/rest/v1/rencana_tujuan?')) {
                return Http::response([['id_rencana' => 9, 'urutan' => 1, 'tempat_slug' => 'tujuan-satu']]);
            }

            return str_contains($request->url(), 'osrm.test')
                ? Http::response([], 500)
                : Http::response([]);
        });
    }

    protected function tearDown(): void
    {
        Katalog::forgetCache();

        parent::tearDown();
    }

    public function test_route_page_accepts_multiple_manual_destinations_and_three_transport_modes(): void
    {
        $query = http_build_query([
            'minat' => ['sejarah'],
            'durasi' => 4,
            'moda' => ['jalan', 'motor', 'mobil'],
            'mulai' => 'awal',
            'tujuan' => ['tujuan-satu', 'tujuan-dua'],
            'tujuan_dikirim' => 1,
        ]);

        $response = $this->get('/rencana?'.$query);
        $response
            ->assertOk()
            ->assertSee('Susun Sendiri')
            ->assertSee('name="mode" value="manual"', false)
            ->assertSee('name="tujuan[]"', false)
            ->assertSee('tujuan-satu')
            ->assertSee('tujuan-dua')
            ->assertSee('2 tempat')
            ->assertSee('data-peta-mode="rute"', false)
            ->assertSee('data-rute=', false);

        preg_match('/data-rute="([^"]+)"/', $response->getContent(), $matches);
        $rute = json_decode(html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5), true);
        $this->assertSame('awal', $rute[0]['nama'] ?? null);
        $this->assertTrue($rute[0]['awal'] ?? false);
        $this->assertCount(3, $rute);
    }

    public function test_route_page_first_shows_only_the_two_planning_modes(): void
    {
        $this->get('/rencana')
            ->assertOk()
            ->assertSee('Susun Otomatis')
            ->assertSee('Susun Sendiri')
            ->assertSee('Pilih salah satu cara penyusunan rute')
            ->assertDontSee('data-rencana-form', false)
            ->assertDontSee('name="minat[]"', false)
            ->assertDontSee('name="tujuan[]"', false);
    }

    public function test_manual_mode_link_with_location_start_opens_the_form_without_validation(): void
    {
        $response = $this->get('/rencana?mode=manual&mulai=lokasi')
            ->assertOk()
            ->assertSee('Susun Sendiri')
            ->assertSee('name="tujuan[]"', false)
            ->assertSee('name="mulai"', false)
            ->assertSee('Lokasi saya sekarang')
            ->assertSee('data-pratinjau-kosong', false)
            ->assertDontSee('Pilih setidaknya satu tempat tujuan');

        preg_match('/<div class="slip"[^>]*data-pratinjau-daftar[^>]*>/', $response->getContent(), $preview);
        $this->assertStringContainsString('hidden', $preview[0] ?? '');
    }

    public function test_manual_mode_link_preselects_its_destination_without_submitting_the_route(): void
    {
        $this->get('/rencana?mode=manual&mulai=lokasi&tujuan%5B0%5D=tujuan-satu')
            ->assertOk()
            ->assertSee('name="tujuan[]" value="tujuan-satu" checked', false)
            ->assertSee('name="tujuan_dikirim" value="1"', false)
            ->assertSee('name="moda[]" value="jalan" checked', false)
            ->assertDontSee('data-peta-mode="rute"', false)
            ->assertDontSee('Lokasimu belum terbaca.');
    }

    public function test_manual_mode_shows_selected_destinations_in_the_right_panel_before_building_the_route(): void
    {
        $response = $this->get('/rencana?'.http_build_query([
            'mode' => 'manual',
            'mulai' => 'lokasi',
            'tujuan' => ['tujuan-satu', 'tujuan-dua'],
        ]))->assertOk();

        $panel = substr($response->getContent(), strpos($response->getContent(), '<section class="rencana__hasil"'));
        $this->assertStringContainsString('Tempat tujuan pilihanmu', $panel);
        preg_match('/<div class="slip"[^>]*data-pratinjau-daftar[^>]*>/', $panel, $preview);
        $this->assertNotEmpty($preview);
        $this->assertStringNotContainsString('hidden', $preview[0]);
        $this->assertStringContainsString('tujuan-satu', $panel);
        $this->assertStringContainsString('tujuan-dua', $panel);
        $this->assertStringNotContainsString('Rutemu muncul di sini', $panel);
        $posisiFoto = strpos($panel, '<img');
        $posisiJudul = strpos($panel, 'Tempat tujuan pilihanmu');
        $this->assertNotFalse($posisiFoto);
        $this->assertLessThan($posisiJudul, $posisiFoto);
    }

    public function test_automatic_mode_shows_preferences_but_not_manual_destinations(): void
    {
        $query = http_build_query([
            'mode' => 'otomatis',
            'minat' => ['sejarah'],
            'durasi' => 4,
            'moda' => ['motor'],
            'mulai' => 'awal',
        ]);

        $this->get('/rencana?'.$query)
            ->assertOk()
            ->assertSee('Susun Otomatis')
            ->assertSee('name="minat[]"', false)
            ->assertSee('name="durasi"', false)
            ->assertSee('name="moda[]"', false)
            ->assertDontSee('name="tujuan[]"', false);
    }

    public function test_automatic_mode_accepts_a_custom_duration_between_one_and_twenty_four_hours(): void
    {
        $query = http_build_query([
            'mode' => 'otomatis',
            'minat' => ['sejarah'],
            'durasi' => 'kustom',
            'durasi_kustom' => 5,
            'moda' => ['motor'],
            'mulai' => 'awal',
        ]);

        $this->get('/rencana?'.$query)
            ->assertOk()
            ->assertSee('value="kustom" data-durasi-custom-radio checked', false)
            ->assertSee('name="durasi_kustom" min="1" max="24" step="1"', false)
            ->assertSee('value="5"', false)
            ->assertSee('<dd>5 jam</dd>', false);
    }

    public function test_automatic_mode_rejects_a_custom_duration_above_twenty_four_hours(): void
    {
        $query = http_build_query([
            'mode' => 'otomatis',
            'minat' => ['sejarah'],
            'durasi' => 'kustom',
            'durasi_kustom' => 25,
            'moda' => ['motor'],
            'mulai' => 'awal',
        ]);

        $this->get('/rencana?'.$query)
            ->assertRedirect()
            ->assertSessionHasErrors('durasi');
    }

    public function test_manual_mode_accepts_selected_destinations_and_transport_without_automatic_preferences(): void
    {
        $query = http_build_query([
            'mode' => 'manual',
            'mulai' => 'awal',
            'tujuan' => ['tujuan-satu', 'tujuan-dua'],
            'moda' => ['motor'],
        ]);

        $response = $this->get('/rencana?'.$query)
            ->assertOk()
            ->assertSee('name="tujuan[]"', false)
            ->assertSee('name="mulai"', false)
            ->assertDontSee('name="minat[]"', false)
            ->assertDontSee('name="durasi"', false)
            ->assertSee('name="moda[]" value="motor" checked', false)
            ->assertSee('2 tujuan dipilih');

        preg_match('/data-rute="([^"]+)"/', $response->getContent(), $matches);
        $rute = json_decode(html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5), true);
        $this->assertSame('Motor', $rute[1]['moda'] ?? null);
    }

    public function test_manual_route_includes_all_selected_places_even_when_it_takes_longer_than_eight_hours(): void
    {
        $tempat = ['awal' => $this->tempat('awal', 3.5900, 98.6700)];
        $tujuan = [];
        for ($i = 1; $i <= 10; $i++) {
            $slug = 'tujuan-'.$i;
            $tempat[$slug] = array_replace($this->tempat($slug, 3.5900, 98.6700), ['singgah' => 60]);
            $tujuan[] = $slug;
        }
        (new ReflectionProperty(Katalog::class, 'entities'))->setValue(null, $tempat);

        $this->get('/rencana?'.http_build_query([
            'mode' => 'manual',
            'mulai' => 'awal',
            'tujuan' => $tujuan,
            'moda' => ['motor'],
        ]))
            ->assertOk()
            ->assertSee('10 tujuan dipilih')
            ->assertSee('10 tempat')
            ->assertSee('Motor')
            ->assertSee('Perkiraan durasi rute')
            ->assertDontSee('harus muat dalam durasi');
    }

    public function test_guest_manual_route_map_includes_a_place_start_and_one_destination(): void
    {
        $query = http_build_query([
            'minat' => ['sejarah'],
            'durasi' => 4,
            'moda' => ['motor'],
            'mulai' => 'awal',
            'tujuan' => ['tujuan-satu'],
            'tujuan_dikirim' => 1,
        ]);

        $response = $this->get('/rencana?'.$query)
            ->assertOk()
            ->assertSee('Masuk untuk menyimpan')
            ->assertSee('data-peta-mode="rute"', false);

        preg_match('/data-rute="([^"]+)"/', $response->getContent(), $matches);
        $rute = json_decode(html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5), true);
        $this->assertSame('awal', $rute[0]['nama'] ?? null);
        $this->assertSame('tujuan-satu', $rute[1]['nama'] ?? null);
        $this->assertCount(2, $rute);
    }

    public function test_saved_plan_edit_loads_only_for_its_owner_and_preserves_destinations(): void
    {
        $this->withSession(['pengguna' => [
            'id' => 7,
            'nama' => 'Wisatawan',
            'email' => 'wisatawan@example.test',
            'peran' => 'wisatawan',
        ]])
            ->get('/rencana?edit=mdn-abcd')
            ->assertOk()
            ->assertSee('Simpan perubahan')
            ->assertSee('action="'.route('rencana.perbarui', 'mdn-abcd').'"', false)
            ->assertSee('value="tujuan-satu" checked', false);

        $this->withSession(['pengguna' => [
            'id' => 8,
            'nama' => 'Wisatawan lain',
            'email' => 'lain@example.test',
            'peran' => 'wisatawan',
        ]])
            ->get('/rencana?edit=mdn-abcd')
            ->assertNotFound();
    }

    public function test_saved_plans_page_shows_edit_and_delete_actions(): void
    {
        $response = $this->withSession([
            'pengguna' => [
                'id' => 7,
                'nama' => 'Wisatawan',
                'email' => 'wisatawan@example.test',
                'peran' => 'wisatawan',
            ],
            'pesan' => 'Rencana perjalanan berhasil disimpan.',
        ])
            ->get('/rencana/saya')
            ->assertOk()
            ->assertSee('Rencana saya')
            ->assertSee('Rute museum')
            ->assertSee(route('rencana.bagikan', 'mdn-abcd'), false)
            ->assertSee('Detail')
            ->assertSee(route('rencana', ['edit' => 'mdn-abcd']), false)
            ->assertSee(route('rencana.hapus', 'mdn-abcd'), false)
            ->assertSee('name="_method" value="DELETE"', false);

        $this->assertSame(1, substr_count($response->getContent(), 'Rencana perjalanan berhasil disimpan.'));

        $response = $this->withSession([
            'pengguna' => [
                'id' => 7,
                'nama' => 'Wisatawan',
                'email' => 'wisatawan@example.test',
                'peran' => 'wisatawan',
            ],
            'pesan' => 'Rencana perjalanan berhasil dihapus.',
        ])->get('/rencana/saya')->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), 'Rencana perjalanan berhasil dihapus.'));
    }

    private function tempat(string $slug, float $lat, float $lng): array
    {
        return [
            'slug' => $slug,
            'jenis' => 'tempat',
            'nama' => $slug,
            'kategori' => 'sejarah',
            'foto' => null,
            'kecamatan' => 'Medan',
            'lat' => $lat,
            'lng' => $lng,
            'singgah' => 15,
            'jam' => '',
            'jam_menit' => null,
            'tiket' => [],
            'akses_gratis' => true,
        ];
    }
}
