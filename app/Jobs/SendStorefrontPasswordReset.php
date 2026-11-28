<?php

namespace App\Jobs;

use App\Mail\StorefrontPasswordResetMail;
use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendStorefrontPasswordReset implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 2;

    public function __construct(private int $tenant, private string $email, private string $slug) {}

    public static function mailer(): ?string
    {
        $mailer = config('mail.storefront_reset');
        $transport = $mailer ? config('mail.mailers.'.$mailer.'.transport') : null;
        $allowed = ['smtp', 'sendmail', 'ses', 'ses-v2', 'mailgun', 'postmark', 'resend'];
        if (app()->environment('testing')) {
            $allowed[] = 'array';
        } elseif (config('queue.default') === 'sync') {
            return null;
        }

        return in_array($transport, $allowed, true) ? $mailer : null;
    }

    public function handle(): void
    {
        $mailer = self::mailer();
        if (! $mailer) {
            return;
        }
        $token = DB::transaction(function (): ?string {
            if (! Tenant::query()->lockForUpdate()->find($this->tenant)
                || ! DB::table('online_stores')->where('tenant_id', $this->tenant)->where('slug', $this->slug)->exists()) {
                return null;
            }
            $identity = DB::table('online_identities')->where('tenant_id', $this->tenant)->where('email', $this->email)->first(['id']);
            if (! $identity) {
                return null;
            }
            $token = bin2hex(random_bytes(32));
            DB::table('online_password_resets')->updateOrInsert(['tenant_id' => $this->tenant, 'identity_id' => $identity->id],
                ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30)]);

            return $token;
        }, 3);
        if (! $token) {
            return;
        }
        $base = rtrim((string) config('app.url'), '/');
        $link = $base.'/shop/'.rawurlencode($this->slug).'/account#reset='.$token;
        try {
            Mail::mailer($mailer)->to($this->email)->send(new StorefrontPasswordResetMail($link));
        } catch (Throwable) {
            throw new RuntimeException('Storefront password recovery email could not be sent.');
        }
    }
}
