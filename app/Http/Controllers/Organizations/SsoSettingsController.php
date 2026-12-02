<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SsoConnection;
use App\Models\SsoDomain;
use App\Support\Audit;
use App\Support\Auth\SingleSignOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** The owner sets up single sign-on: the identity provider and the proven email domains. */
class SsoSettingsController extends Controller
{
    public function show(Organization $organization): View
    {
        return view('sso.settings', [
            'organization' => $organization,
            'connection' => SsoConnection::first(),
            'domains' => SsoDomain::orderBy('domain')->get(),
            'callback' => route('sso.callback'),
        ]);
    }

    public function save(Request $request, Organization $organization): RedirectResponse
    {
        $connection = SsoConnection::first();

        $data = $request->validate([
            'issuer' => ['required', 'url:https', 'max:500'],
            'client_id' => ['required', 'string', 'max:500'],
            'client_secret' => [$connection ? 'nullable' : 'required', 'string', 'max:2000'],
            'default_role' => ['required', Rule::in(['member', 'viewer'])],
        ]);

        $issuer = rtrim($data['issuer'], '/');
        Cache::forget('oidc:'.sha1($issuer));

        try {
            SingleSignOn::discover($issuer);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['issuer' => __('The provider\'s settings could not be read from :url. Check the issuer address.', ['url' => $issuer.'/.well-known/openid-configuration'])]);
        }

        $connection ??= new SsoConnection;
        $connection->fill([
            'issuer' => $issuer,
            'client_id' => $data['client_id'],
            'default_role' => $data['default_role'],
            'enforce' => $request->boolean('enforce'),
            'active' => $request->boolean('active'),
        ]);
        if (filled($data['client_secret'] ?? null)) {
            $connection->client_secret = $data['client_secret'];
        }
        $connection->organization_id = $organization->id;
        $connection->created_by ??= $request->user()->id;
        $connection->save();

        Audit::record($organization, 'sso.configured', null, ['issuer' => $issuer, 'active' => $connection->active, 'enforce' => $connection->enforce], $issuer);

        return back()->with('status', __('Single sign-on saved.'));
    }

    public function addDomain(Request $request, Organization $organization): RedirectResponse
    {
        $domain = Str::lower(trim((string) $request->validate(['domain' => ['required', 'string', 'max:253']])['domain']));
        $domain = preg_replace('/^@/', '', $domain);

        if (! SingleSignOn::isClaimable($domain)) {
            throw ValidationException::withMessages(['domain' => __('Use your organization\'s own domain, such as gondarbuilders.com. Public mail services cannot be used.')]);
        }

        if (SsoDomain::where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => __('This domain is already listed.')]);
        }

        $record = new SsoDomain(['domain' => $domain]);
        $record->forceFill(['organization_id' => $organization->id, 'verification_token' => Str::lower(Str::random(32))])->save();

        return back()->with('status', __('Domain added. Add the TXT record shown, then press Verify.'));
    }

    public function verifyDomain(Organization $organization, int $domainId): RedirectResponse
    {
        $domain = SsoDomain::findOrFail($domainId);

        return SingleSignOn::verify($domain)
            ? back()->with('status', __(':domain is verified.', ['domain' => $domain->domain]))
            : back()->withErrors(['domain' => __('The TXT record for :domain was not found yet (or another organization verified it first). DNS changes can take up to an hour.', ['domain' => $domain->domain])]);
    }

    public function removeDomain(Organization $organization, int $domainId): RedirectResponse
    {
        $domain = SsoDomain::findOrFail($domainId);
        $domain->delete();
        Audit::record($organization, 'sso.domain_removed', null, ['domain' => $domain->domain], $domain->domain);

        return back()->with('status', __('Domain removed.'));
    }
}
