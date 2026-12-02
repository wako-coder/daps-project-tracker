<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Projects\GuestAccess;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The pages anyone can see without an account. */
class PublicController extends Controller
{
    public function home(Request $request): View|RedirectResponse
    {
        if (! $request->user()) {
            return view('home');
        }

        // The organization they chose as their default, while they are still in it.
        $default = $request->user()->default_organization_id;
        if ($default && Tenant::bypass(fn () => $request->user()->organizations()->whereKey($default)->exists())) {
            return redirect()->route('dashboard.show', $default);
        }

        // Most people belong to one organization: take them straight to it.
        $organizations = Tenant::bypass(fn () => $request->user()->organizations()->limit(2)->get(['organizations.id']));

        if ($organizations->count() === 1) {
            return redirect()->route('organizations.show', $organizations->first());
        }

        // No organization: a guest following a shared project goes there; anyone else sets one up (/orgs shows the form).
        if ($organizations->isEmpty() && GuestAccess::isGuest($request->user())) {
            return redirect()->route('shared.index');
        }

        return redirect()->route('organizations.index');
    }

    public function terms(): View
    {
        return view('legal.page', [
            'title' => __('Terms of service'),
            'updated' => '2026-12-02',
            'sections' => [
                __('The service') => [
                    __('Hojiko lets an organization plan projects, set budgets, record expenses and produce reports. You may use it for your own organization\'s work.'),
                ],
                __('Your account') => [
                    __('Keep your password to yourself and tell us if you think someone else has used your account. The owner of an organization decides who its members are and what they may do.'),
                ],
                __('Your data') => [
                    __('What you enter belongs to your organization. You can download all of it at any time, and delete the organization, after which it is erased within 30 days.'),
                ],
                __('Plans and payment') => [
                    __('A new organization gets a free trial. After it, the organization continues on the Free plan unless a paid plan is bought. If a paid period ends, nothing is deleted: only adding beyond the Free limits stops.'),
                ],
                __('Acceptable use') => [
                    __('Do not use the service to break the law, to store other people\'s data without the right to, or to try to reach another organization\'s data.'),
                ],
            ],
        ]);
    }

    public function privacy(): View
    {
        return view('legal.page', [
            'title' => __('Privacy policy'),
            'updated' => '2026-12-02',
            'sections' => [
                __('What we keep') => [
                    __('Your name, email address and password (stored only as a one-way hash); what your organization enters (projects, tasks, budgets, expenses, comments, files); and a log of changes, with the time and the internet address they came from.'),
                ],
                __('Why') => [
                    __('To provide the service to you and your organization, to keep it secure, and to let your organization see who changed what.'),
                ],
                __('Who can see it') => [
                    __('Only the members of your organization, according to their role. Our own staff can see an organization\'s name, plan and usage, and act on it only to confirm payments or respond to abuse; anything they change is written to your organization\'s own log.'),
                ],
                __('Your choices') => [
                    __('You can correct your details on your account page, download your organization\'s data, delete your account, and delete your organization.'),
                ],
                __('How long') => [
                    __('Until you delete it. A deleted organization is erased, files included, 30 days after deletion.'),
                ],
            ],
        ]);
    }
}
