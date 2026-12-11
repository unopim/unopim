<?php

namespace Webkul\Admin\Http\Controllers\User;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Webkul\Admin\Http\Controllers\Controller;

class ForgetPasswordController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return View
     */
    public function create(): View|RedirectResponse
    {
        if (auth()->guard('admin')->check()) {
            return redirect()->route('admin.dashboard.index');
        } else {
            $previous = url()->previous();
            $appHost = parse_url(config('app.url'), PHP_URL_HOST);
            $previousHost = parse_url($previous, PHP_URL_HOST);

            if ($previousHost === $appHost && str_contains($previous, 'admin')) {
                $intendedUrl = $previous;
            } else {
                $intendedUrl = route('admin.dashboard.index');
            }

            session()->put('url.intended', $intendedUrl);

            return view('admin::users.forget-password.create');
        }
    }

    /**
     * Send the reset link.
     *
     * The mail server is checked before the account is looked up, and a later send failure is only reported,
     * so the response never reveals whether the email belongs to an admin.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $this->validate(request(), [
            'email' => 'required|email',
        ]);

        if (! $this->mailServerIsReachable()) {
            return $this->mailFailureResponse();
        }

        rescue(fn () => $this->broker()->sendResetLink(request(['email'])));

        $message = trans('admin::app.users.forget-password.create.reset-link-sent');

        if (request()->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        session()->flash('success', $message);

        return redirect()->route('admin.forget_password.create');
    }

    /**
     * Get the broker to be used during password reset.
     */
    public function broker(): PasswordBroker
    {
        return Password::broker('admins');
    }

    /**
     * Whether the mail server accepts a connection; transports that cannot be checked without sending count as reachable.
     *
     * The result is kept for a minute per mail server, so anonymous requests cannot open a connection each.
     */
    protected function mailServerIsReachable(): bool
    {
        $mailer = (array) config('mail.mailers.'.config('mail.default'));

        $key = 'admin.mail-server-reachable.'.hash('sha256', (string) json_encode(Arr::except($mailer, 'password')));

        return Cache::remember($key, now()->addMinute(), fn (): bool => $this->connectToMailServer());
    }

    /**
     * Open a connection to the mail server, reporting a failure.
     */
    protected function connectToMailServer(): bool
    {
        try {
            $transport = Mail::mailer()->getSymfonyTransport();

            if ($transport instanceof SmtpTransport) {
                $transport->start();
            }
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /**
     * Warn about the mail configuration with a 200, as a mail failure is an operator setting and not a server error.
     */
    protected function mailFailureResponse(): RedirectResponse|JsonResponse
    {
        $warning = trans('admin::app.users.forget-password.create.email-settings-error');

        if (request()->wantsJson()) {
            return response()->json([
                'message' => $warning,
                'type'    => 'warning',
            ]);
        }

        session()->flash('warning', $warning);

        return redirect()->route('admin.forget_password.create');
    }
}
