<?php

namespace App\Http\Responses;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class HttpErrorPage
{
    public static function wantsJson(Request $request): bool
    {
        return $request->is('api', 'api/*') || (! $request->header('X-Inertia') && $request->expectsJson());
    }

    public static function forException(Throwable $e, Request $request): ?Response
    {
        // Let Laravel negotiate login redirects, field-level errors and explicit responses.
        if (self::wantsJson($request) || $e instanceof AuthenticationException || $e instanceof ValidationException || $e instanceof HttpResponseException) {
            return null;
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        if ($status < 400 || $status > 599) {
            return null;
        }

        $message = null;
        if ($e instanceof HttpExceptionInterface && ! $e->getPrevious() && in_array($status, [403, 404, 409, 410, 422, 423], true)) {
            $detail = trim($e->getMessage());
            if ($detail !== '' && strcasecmp($detail, Response::$statusTexts[$status]) !== 0
                && ! str_starts_with($detail, 'The route ') && ! str_starts_with($detail, 'No route found')) {
                $message = $detail;
            }
        }

        $response = self::render($request, $status, $message);
        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add($e->getHeaders());
        }

        return $response;
    }

    public static function render(Request $request, int $status, ?string $message = null, bool $maintenance = false): Response
    {
        [$title, $description] = match ($status) {
            400 => ['অনুরোধটি বোঝা যায়নি', 'পেজটি আবার খুলে তথ্য যাচাই করুন।'],
            401 => ['লগইন প্রয়োজন', 'এই পেজটি দেখতে আপনার অ্যাকাউন্টে লগইন করুন।'],
            403 => ['প্রবেশের অনুমতি নেই', 'এই কাজের জন্য অনুমতি প্রয়োজন। প্রয়োজনে আপনার প্রশাসকের সঙ্গে যোগাযোগ করুন।'],
            404 => ['পেজ খুঁজে পাওয়া যায়নি', 'লিংকটি পরীক্ষা করুন। পেজটি সরানো হয়ে থাকতে পারে।'],
            405 => ['এভাবে পেজটি খোলা যায় না', 'মূল পেজে ফিরে সংশ্লিষ্ট ফর্ম বা বাটন ব্যবহার করুন।'],
            408, 504 => ['অপেক্ষার সময় শেষ হয়েছে', 'কিছু জমা দিয়ে থাকলে আবার পাঠানোর আগে তার অবস্থা দেখে নিন।'],
            409, 412, 428 => ['সর্বশেষ তথ্য যাচাই করুন', 'রেকর্ডটি আবার খুলে বর্তমান তথ্য দেখে চেষ্টা করুন।'],
            410 => ['এই লিংকটির মেয়াদ শেষ', 'যেখান থেকে লিংকটি পেয়েছিলেন সেখানে ফিরে নতুন করে খুলুন।'],
            413 => ['পাঠানো ফাইল বা তথ্য অতিরিক্ত বড়', 'ফাইলের আকার কমিয়ে আবার চেষ্টা করুন।'],
            414, 431 => ['অনুরোধটি অতিরিক্ত বড়', 'মূল পেজ থেকে নতুন করে লিংকটি খুলুন।'],
            415 => ['ফাইলের ধরন গ্রহণযোগ্য নয়', 'ফর্মে উল্লেখ করা ধরনের ফাইল বেছে নিন।'],
            419 => ['সেশনের মেয়াদ শেষ হয়েছে', 'আবার লগইন করে ফর্মটি খুলুন।'],
            422 => ['তথ্য যাচাই করা প্রয়োজন', 'ফর্মে ফিরে তথ্যগুলো যাচাই করে আবার জমা দিন।'],
            423 => ['রেকর্ডটি আপাতত লক করা আছে', 'কিছুক্ষণ পরে রেকর্ডটি আবার খুলুন।'],
            429 => ['অল্প সময়ে অনেকবার চেষ্টা করা হয়েছে', 'কিছুক্ষণ অপেক্ষা করে আবার চেষ্টা করুন।'],
            500 => ['সার্ভারে সমস্যা হয়েছে', 'কিছু জমা দিয়ে থাকলে আবার পাঠানোর আগে তার অবস্থা দেখে নিন।'],
            502, 503 => ['সেবা সাময়িকভাবে বন্ধ আছে', 'কিছুক্ষণ পরে আবার পেজটি খুলুন।'],
            default => $status >= 500
                ? ['সেবা দিতে সমস্যা হচ্ছে', 'কিছুক্ষণ পরে আবার চেষ্টা করুন।']
                : ['অনুরোধটি সম্পন্ন করা যায়নি', 'মূল পেজে ফিরে তথ্য ও লিংক যাচাই করুন।'],
        };

        $props = [
            'status' => $status,
            'title' => $maintenance ? 'সাইট রক্ষণাবেক্ষণে রয়েছে' : $title,
            'message' => $message ?? $description,
            'action' => match (true) {
                $maintenance => ['href' => 'https://wa.me/8801717893432', 'label' => 'WhatsApp-এ সহায়তা নিন'],
                in_array($status, [401, 419], true) => ['href' => route('login', [], false), 'label' => 'লগইন করুন'],
                $request->routeIs('member.loan-applications.submit') => ['href' => route('member.loan-applications.index', [], false), 'label' => 'ঋণ আবেদনের তালিকায় ফিরুন'],
                default => null,
            },
        ];

        // A direct visit must work even when the frontend build or database is unavailable.
        // Inertia visits only need these props; avoid evaluating shared dashboard queries.
        if ($request->header('X-Inertia')) {
            // Inertia uses props.errors to distinguish failed visits from successful form saves.
            $props['errors'] = ['error' => $props['message']];
            $page = new InertiaResponse('errors/HttpError', $props, version: Inertia::getVersion());
            $response = $page->toResponse($request)->setStatusCode($status);
        } else {
            $response = response()->view('errors.http', $props, $status);
        }
        $response->setVary('X-Inertia', false);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
