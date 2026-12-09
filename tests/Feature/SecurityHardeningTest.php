<?php

namespace Tests\Feature;

use App\Models\Iqro;
use App\Models\Kelas;
use App\Models\Pengaturan;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'guru']);
        $perm = Permission::firstOrCreate(['name' => 'kelola-spp']);
        $adminRole->givePermissionTo($perm);
    }

    public function test_exposed_maintenance_routes_and_public_scripts_are_removed(): void
    {
        $this->assertFileDoesNotExist(public_path('audit.php'));
        $this->assertFileDoesNotExist(public_path('bersihkan.php'));
        $this->assertFileDoesNotExist(public_path('migrasi.php'));

        $this->get('/migrasi-lemon?key=lemon-migration-2026')->assertNotFound();
        $this->get('/bersihkan-lemon?key=lemon-clean-2026')->assertNotFound();
    }

    public function test_security_headers_are_present_on_responses(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertNotEmpty($response->headers->get('Permissions-Policy'));
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy'));
    }

    public function test_authenticated_html_responses_disable_browser_caching(): void
    {
        $admin = User::factory()->create(['nip' => 'ADM_CACHE']);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_confirm_password_works_even_when_user_email_is_null(): void
    {
        $user = User::factory()->create([
            'nip' => 'NO_EMAIL_USER',
            'email' => null,
        ]);

        $this->actingAs($user)
            ->post('/confirm-password', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_last_admin_cannot_delete_own_account_via_profile(): void
    {
        $admin = User::factory()->create(['nip' => 'LAST_ADM']);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->delete('/profile', [
            'password' => 'password',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_guru_password_must_be_at_least_8_characters(): void
    {
        $admin = User::factory()->create(['nip' => 'ADM_PWD']);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->post(route('master.guru.store'), [
            'nip' => 'GUR_SHORT_PWD',
            'name' => 'Guru Password Pendek',
            'password' => '123456',
            'roles' => ['guru'],
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_login_rate_limits_excessive_attempts_from_same_ip(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->post('/login', [
                'nip' => "UNKNOWN_{$i}",
                'password' => 'wrong-pass',
            ]);
        }

        $response = $this->post('/login', [
            'nip' => 'UNKNOWN_99',
            'password' => 'wrong-pass',
        ]);

        $response->assertSessionHasErrors('nip');
        $this->assertStringContainsString('detik', (string) session('errors')->first('nip'));
    }

    public function test_extreme_or_malformed_date_and_month_params_do_not_crash(): void
    {
        $admin = User::factory()->create(['nip' => 'ADM_DATE']);
        $admin->assignRole('admin');

        $kelas = Kelas::create(['nama_kelas' => 'Kelas Test']);
        $siswa = Siswa::create([
            'nis' => '9001',
            'nama_siswa' => 'Santri Uji',
            'nama_orang_tua' => 'Wali Uji',
            'kelas_id' => $kelas->id,
        ]);
        Pengaturan::set('spp_nominal_default', 150000);

        $this->actingAs($admin)
            ->get(route('presensi.index', ['tanggal' => 'bukan-tanggal']))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('presensi.rekap', ['bulan' => 999999, 'tahun' => 999999]))
            ->assertOk();

        $pdfResponse = $this->actingAs($admin)
            ->get(route('spp.surat-tunggakan', [
                'siswa' => $siswa->id,
                'bulan' => 10000000,
                'tahun' => 999999,
            ]));

        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('content-type', 'application/pdf');
    }

    public function test_massal_spp_rejects_students_not_in_selected_class(): void
    {
        $admin = User::factory()->create(['nip' => 'ADM_SPP']);
        $admin->assignRole('admin');

        $kelasA = Kelas::create(['nama_kelas' => 'Kelas A']);
        $kelasB = Kelas::create(['nama_kelas' => 'Kelas B']);

        $siswaB = Siswa::create([
            'nis' => '9002',
            'nama_siswa' => 'Santri Kelas B',
            'nama_orang_tua' => 'Wali B',
            'kelas_id' => $kelasB->id,
        ]);

        Pengaturan::set('spp_nominal_default', 150000);

        $response = $this->actingAs($admin)->post(route('spp.massal.store'), [
            'kelas_id' => $kelasA->id,
            'bulan' => 11,
            'tahun' => 2026,
            'nominal' => 150000,
            'tgl_bayar' => now()->toDateString(),
            'siswa_ids' => [$siswaB->id],
        ]);

        $response->assertSessionHasErrors('siswa_ids');
        $this->assertDatabaseCount('pembayaran_spps', 0);
    }

    public function test_like_wildcards_are_escaped_in_search_queries(): void
    {
        $admin = User::factory()->create(['nip' => 'ADM_SEARCH']);
        $admin->assignRole('admin');

        $kelas = Kelas::create(['nama_kelas' => 'Kelas Mawar']);
        Siswa::create([
            'nis' => '9003',
            'nama_siswa' => 'Zaid Al-Farisi',
            'nama_orang_tua' => 'Bapak Zaid',
            'kelas_id' => $kelas->id,
        ]);

        Iqro::create([
            'nama_iqro' => 'Iqro Jilid 1',
            'jumlah_halaman' => 30,
        ]);

        $resSiswa = $this->actingAs($admin)->get(route('master.siswa.index', ['q' => '%%%']));
        $resSiswa->assertOk();
        $resSiswa->assertDontSee('Zaid Al-Farisi');

        $resIqro = $this->actingAs($admin)->get(route('katalog.iqro.index', ['q' => '___']));
        $resIqro->assertOk();
        $resIqro->assertDontSee('Iqro Jilid 1');
    }

    public function test_secure_session_and_dompdf_defaults(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertTrue((bool) config('session.encrypt'));
        $this->assertFalse((bool) config('dompdf.options.enable_php'));
        $this->assertFalse((bool) config('dompdf.options.enable_remote'));
        $this->assertFalse((bool) config('dompdf.options.enable_javascript'));
    }
}
