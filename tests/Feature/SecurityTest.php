<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use DatabaseTransactions;

    private string $logDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logDir = sys_get_temp_dir() . '/nochi-sec-' . uniqid();
        config(['logging.channels.security.path' => $this->logDir . '/security.log']);
    }

    private function securityLog(): string
    {
        return implode('', array_map('file_get_contents', glob($this->logDir . '/*.log')));
    }

    private function makeUser(array $attributes = []): User
    {
        $name = 'sec_' . uniqid();

        return User::create($attributes + [
            'name' => $name, 'username' => $name, 'email' => $name . '@example.test',
            'password' => 'rahasia-123', 'role' => 'user', 'is_active' => true,
        ]);
    }

    public function test_staff_is_denied_and_logged(): void
    {
        $this->actingAs($this->makeUser())->get('/pengeluaran')->assertRedirect('/login');
        $this->actingAs($this->makeUser())->post('/master/users/store', [])->assertRedirect('/');
        $log = $this->securityLog();
        $this->assertStringContainsString('/pengeluaran', $log);
        $this->assertStringContainsString('/master/users/store', $log);
    }

    public function test_deactivated_admin_session_is_closed(): void
    {
        $this->actingAs($this->makeUser(['role' => 'admin', 'is_active' => false]))->get('/master/hak-akses')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_throttled(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['login' => 'admin', 'password' => 'salah'])->assertRedirect();
        }
        $this->post('/login', ['login' => 'admin', 'password' => 'salah'])->assertStatus(429);
        $this->assertStringContainsString('LOGIN_GAGAL', $this->securityLog());
    }

    public function test_receipt_extension_comes_from_content_not_client(): void
    {
        $image = UploadedFile::fake()->image('nota.png');
        $file = new UploadedFile($image->getPathname(), 'nota.pht', 'image/png', null, true);
        $purpose = 'sec ' . uniqid();
        $this->actingAs($this->makeUser(['role' => 'admin']))->post('/pengeluaran', [
            'date' => '2026-12-29', 'category' => 'x', 'subcategory' => 'y', 'purpose' => $purpose,
            'amount' => 1000, 'receipt_photo' => $file,
        ])->assertSessionHasNoErrors();
        $path = Expense::where('purpose', $purpose)->firstOrFail()->receipt_photo;
        @unlink(public_path($path));
        $this->assertStringEndsWith('.png', $path);
    }

    public function test_login_page_records_gps_without_login(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('lokasi'), false);
        $this->post('/lokasi', ['gps' => '-6.200000,106.816666,12'])->assertNoContent();
        $this->assertStringContainsString('BUKA_LOGIN', $this->securityLog());
        $this->assertStringContainsString('"gps":"-6.200000,106.816666,12"', $this->securityLog());
    }

    public function test_login_records_gps_and_ignores_invalid_value(): void
    {
        $login = ['login' => $this->makeUser(['role' => 'admin'])->username, 'password' => 'rahasia-123'];

        $this->post('/login', $login + ['gps' => '-6.200000,106.816666,12']);
        $this->assertAuthenticated();
        $this->assertStringContainsString('LOGIN_BERHASIL {"user":"' . $login['login'] . '"', $this->securityLog());
        $this->assertStringContainsString('"gps":"-6.200000,106.816666,12"', $this->securityLog());

        auth()->logout();
        $this->post('/login', ['password' => 'salah', 'gps' => '<b>palsu</b>'] + $login);
        $this->assertStringContainsString('LOGIN_GAGAL', $this->securityLog());
        $this->assertStringNotContainsString('palsu', $this->securityLog());
        $this->assertStringNotContainsString('rahasia-123', $this->securityLog());
    }
}
