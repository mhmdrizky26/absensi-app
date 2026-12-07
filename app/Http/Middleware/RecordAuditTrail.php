<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes the audit trail in one place, so new routes are covered too: every
 * request that changes something (logins included), every download of personal
 * data and every blocked attempt.
 */
class RecordAuditTrail
{
    /**
     * GET routes that hand out personal data.
     */
    private const SENSITIVE_READS = [
        'recap.export.*', 'students.export', 'users.import.accounts', 'academic-years.promotion.archive',
        'attachments.show', 'dispensations.attachment', 'cards.print',
    ];

    /**
     * The gate tablets' heartbeat, sent every minute.
     */
    private const IGNORED = ['gate.status'];

    /**
     * Inputs that are credentials: passwords, tokens, gate codes and card QR text.
     */
    private const SECRET_INPUTS = '/password|token|^code$|^payload$|^_method$/i';

    private const MAX_PAYLOAD_LENGTH = 20000;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Taken before the request runs: logging out forgets the user.
        $user = $request->user();

        $response = $next($request);

        if ($this->shouldRecord($request, $response)) {
            // A failed log is reported to laravel.log instead of breaking an action already done.
            rescue(fn () => $this->record($request, $response, $user ?? $request->user()));
        }

        return $response;
    }

    private function shouldRecord(Request $request, Response $response): bool
    {
        if ($request->routeIs(...self::IGNORED)) {
            return false;
        }

        return ! $request->isMethodSafe()
            || $request->routeIs(...self::SENSITIVE_READS)
            || $response->getStatusCode() === 403;
    }

    private function record(Request $request, Response $response, ?User $user): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? $request->attributes->get('gateStation')?->name,
            'action' => Str::limit($request->route()?->getName() ?? $request->path(), 97),
            'subject' => $this->subject($request),
            'outcome' => $this->outcome($request, $response),
            'status' => $response->getStatusCode(),
            'method' => $request->method(),
            'payload' => $this->payload($request),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250),
        ]);
    }

    /**
     * The records named in the URL, with their names so a deleted one is still known.
     */
    private function subject(Request $request): ?string
    {
        $subjects = [];

        foreach ($request->route()?->parameters() ?? [] as $key => $value) {
            $subjects[] = $value instanceof Model
                ? trim(class_basename($value).'#'.$value->getKey().' '.($value->getAttributes()['name'] ?? ''))
                : "{$key}={$value}";
        }

        return $subjects === [] ? null : Str::limit(implode(', ', $subjects), 147);
    }

    /**
     * Redirects carry failures as flashed messages, not as a status code.
     */
    private function outcome(Request $request, Response $response): string
    {
        $status = $response->getStatusCode();

        if (in_array($status, [401, 403, 429], true)) {
            return 'ditolak';
        }

        $flashed = $request->hasSession() ? $request->session()->get('_flash.new', []) : [];

        return $status >= 400 || array_intersect(['errors', 'error', 'gateClosed'], $flashed) ? 'gagal' : 'berhasil';
    }

    /**
     * What was sent, without credentials. Stored encrypted.
     *
     * @return array<array-key, mixed>
     */
    private function payload(Request $request): array
    {
        $input = $this->withoutSecrets($request->input());

        return strlen((string) json_encode($input)) > self::MAX_PAYLOAD_LENGTH
            ? ['terlalu_besar' => array_keys($input)]
            : $input;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private function withoutSecrets(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            if (! preg_match(self::SECRET_INPUTS, (string) $key)) {
                $clean[$key] = is_array($value) ? $this->withoutSecrets($value) : $value;
            }
        }

        return $clean;
    }
}
