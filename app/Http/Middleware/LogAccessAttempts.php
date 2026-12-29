<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat percobaan akses yang ditolak ke .logs/security-YYYY-MM-DD.log.
 */
class LogAccessAttempts
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $status = $response->getStatusCode();

        // shortcut: penolakan berupa redirect dikenali dari awalan pesannya, ganti ke status 403 bila teks pesan berubah
        $deniedByRedirect = $response->isRedirection() && $request->hasSession()
            && preg_match('/^(Akses Ditolak|Hanya Administrator)/', (string) $request->session()->get('error'));

        if ($deniedByRedirect || in_array($status, [401, 403, 404, 405, 419, 429], true)) {
            self::record('AKSES_DITOLAK', ['status' => $status]);
        }

        return $response;
    }

    public static function record(string $event, array $extra = []): void
    {
        // rescue: folder .logs yang tidak bisa ditulis tidak boleh mematikan aplikasi
        rescue(fn () => Log::channel('security')->warning($event, $extra + [
            'ip' => request()->ip(),
            'user' => Auth::hasUser() ? Auth::user()->username : null,
            'method' => request()->method(),
            'url' => Str::limit(request()->fullUrl(), 500),
            'agent' => Str::limit((string) request()->userAgent(), 200),
            'gps' => self::gps(),
        ]));
    }

    /** "lintang,bujur,akurasi meter" dari form login, atau "ditolak" bila izin lokasi ditolak. */
    private static function gps(): ?string
    {
        $gps = request()->input('gps');

        return is_string($gps) && preg_match('/^(ditolak|-?\d{1,3}\.\d{1,8},-?\d{1,3}\.\d{1,8},\d{1,8})$/D', $gps) ? $gps : null;
    }
}
