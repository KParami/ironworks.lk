<?php

namespace App\Domain\Demo;

use App\Domain\Catalog\Models\Category;
use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Identity\Support\PhoneHasher;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo content for a developer laptop only (IW-112): sample sellers, services, materials, machines, warehouses,
 * vacancies, workers and two open job requests, so the owner can look at the app and website with something on them.
 *
 * Never production or staging: the caller refuses every environment except local/testing. All phone numbers are in
 * the reserved synthetic range (+947000090xx). Every business name starts with "Demo". Listings are created through
 * the real API endpoints (same validation, prices, ownership and audit as a real user) — nothing is written around
 * the domain rules. Turning modules on and enabling all categories here is a laptop shortcut for the settings that
 * staff publish in the admin console.
 */
class DemoData
{
    public const FIRST_PHONE = '+94700009001';

    public const MODULES = ['rentals', 'labour', 'materials', 'property', 'employment'];

    /** @var array<string, string> user id => access token */
    private array $tokens = [];

    /** @var list<array{phone: string, name: string, role: string}> */
    public array $accounts = [];

    public static function alreadyLoaded(): bool
    {
        return User::query()->where('phone_hash', PhoneHasher::hash(self::FIRST_PHONE))->exists();
    }

    public function load(): void
    {
        $this->enableCatalogueAndModules();

        $this->serviceProvider('+94700009001', 'Demo Perera Steel Works', 'Kiribathgoda', 'LK-12', 14, 'Gates, grilles and steel staircases made in our Kiribathgoda workshop.', [
            ['category' => 'C.12', 'price_basis' => 'starting', 'price_amount' => '45000', 'unit' => 'gate', 'note' => 'Swing or sliding, powder coated'],
            ['category' => 'C.14', 'price_basis' => 'per_unit', 'price_amount' => '6500', 'unit' => 'm2'],
            ['category' => 'C.18', 'price_basis' => 'quote_only'],
        ], ['LK-11', 'LK-12']);
        $this->serviceProvider('+94700009002', 'Demo Ruwan Roofing', 'Kadawatha', 'LK-12', 9, 'Roof repairs, new roofs and gutters. Free site visit in Gampaha district.', [
            ['category' => 'B.01', 'price_basis' => 'per_unit', 'price_amount' => '1850', 'unit' => 'sq ft'],
            ['category' => 'B.03', 'price_basis' => 'starting', 'price_amount' => '15000'],
            ['category' => 'B.13', 'price_basis' => 'per_unit', 'price_amount' => '1200', 'unit' => 'm'],
        ], ['LK-12']);
        $this->serviceProvider('+94700009003', 'Demo Nimal Welding', 'Kelaniya', 'LK-12', 20, 'On-site welding and repairs. Small jobs welcome.', [
            ['category' => 'D.05', 'price_basis' => 'hourly', 'price_amount' => '2500'],
            ['category' => 'D.21', 'price_basis' => 'quote_only'],
        ], ['LK-11', 'LK-12', 'LK-13']);

        $this->supplier();
        $this->rentals();
        $this->property();
        $this->employer();
        $this->labour();
        $this->customerRequests();
    }

    private function enableCatalogueAndModules(): void
    {
        Category::query()->where('enabled', false)->update(['enabled' => true]);
        $values = [];
        foreach (self::MODULES as $m) {
            $values['module.'.$m] = ['customer' => true, 'provider' => true, 'min_app_version' => '0.0.0'];
        }
        $checked = ConfigRegistry::validate($values);
        if ($checked['errors'] !== []) {
            throw new RuntimeException('Demo settings are not valid: '.json_encode($checked['errors']));
        }
        $author = $this->demoStaff();
        $version = new ConfigVersion([
            'schema_version' => ConfigRegistry::SCHEMA_VERSION,
            'values' => array_merge(app(ConfigService::class)->effectiveValues(), $checked['values']),
            'created_by_staff_id' => $author->id,
        ]);
        $version->forceFill([
            'state' => ConfigVersion::PUBLISHED,
            'version' => (int) ConfigVersion::query()->max('version') + 1,
            'published_at' => now(), 'effective_at' => now(),
        ])->save();
        app()->forgetInstance(FeatureGate::class);
    }

    private function demoStaff(): StaffUser
    {
        $existing = StaffUser::query()->where('email', 'demo-moderator@example.test')->first();
        if ($existing !== null) {
            return $existing;
        }

        // Nobody signs in with this account; the random password is never shown or stored anywhere else.
        return app(StaffAccountService::class)->create('demo-moderator@example.test', 'Demo moderator', 'Demo-'.Str::random(28).'-x9', [StaffRole::Moderator]);
    }

    private function person(string $phone, string $name, string $role): User
    {
        $user = app(AccountService::class)->findOrCreateByPhone($phone);
        app(AccountService::class)->setDisplayName($user, $name);
        if ($role !== 'CUSTOMER') {
            $this->api($user, 'POST', "/api/v1/actors/{$user->personalActor->id}/roles", ['role' => $role], true);
            // Laptop shortcut for staff verification; on a real server only a verifier can do this.
            ActorRole::query()->where('actor_id', $user->personalActor->id)->where('role', $role)
                ->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }
        $this->accounts[] = ['phone' => $phone, 'name' => $name, 'role' => $role];

        return $user;
    }

    /** @param list<array<string, string>> $services @param list<string> $districts */
    private function serviceProvider(string $phone, string $name, string $town, string $district, int $years, string $bio, array $services, array $districts): void
    {
        $u = $this->person($phone, $name, 'SERVICE_PROVIDER');
        $this->api($u, 'PUT', '/api/v1/me/provider-profile', ['public_name' => $name, 'bio' => $bio.' ('.$town.')', 'bio_locale' => 'en',
            'years_experience' => $years, 'team_size' => 4, 'base_district' => $district, 'published' => true]);
        $this->api($u, 'PUT', '/api/v1/me/provider-profile/services', ['services' => $services]);
        $this->api($u, 'PUT', '/api/v1/me/provider-profile/areas', ['districts' => $districts]);
    }

    private function supplier(): void
    {
        $u = $this->person('+94700009004', 'Demo Kelani Hardware', 'MATERIAL_SUPPLIER');
        $products = [
            ['I.04', 'Box bar 1 x 1 inch (20 ft)', 'Mild steel hollow box bar, 1.6 mm wall, 20 ft lengths.', 'length', '2450.50', ['thickness' => '1.6 mm']],
            ['I.07', 'Tor steel bar 12 mm', 'High tensile reinforcement bar, 12 mm, 40 ft.', 'length', '3150', ['size' => '12 mm']],
            ['I.09', 'Colour roofing sheet 0.47 mm', 'Zinc-aluminium colour sheet, cut to size. Price per sheet of 10 ft.', 'sheet', '5400', ['thickness' => '0.47 mm']],
            ['I.18', 'Cement 50 kg bag', 'Ordinary Portland cement, 50 kg bag.', 'bag', '2350', []],
            ['I.13', 'Welding rods 2.5 mm (5 kg box)', 'General purpose electrodes for mild steel.', 'box', '4800', ['size' => '2.5 mm']],
            ['I.15', 'Red oxide primer 4 L', 'Anti-rust primer for steel work.', 'litre', '1650', []],
        ];
        foreach ($products as [$cat, $name, $desc, $unit, $price, $attrs]) {
            $id = $this->api($u, 'POST', '/api/v1/me/material-products', ['category' => $cat, 'name' => $name, 'description' => $desc, 'attributes' => $attrs,
                'unit' => $unit, 'pricing' => 'fixed', 'price' => $price, 'min_order' => '1', 'district' => 'LK-12', 'collect' => true, 'delivery_fee' => '1500'])['id'];
            $this->api($u, 'POST', "/api/v1/me/material-products/{$id}/stock", ['change' => '50', 'reason' => 'restock']);
            $this->api($u, 'POST', "/api/v1/me/material-products/{$id}/publish", ['published' => true]);
        }
    }

    private function rentals(): void
    {
        $u = $this->person('+94700009005', 'Demo Gampaha Machine Hire', 'TOOL_RENTAL_PROVIDER');
        $items = [
            ['G.12', 'Welding machine 300A', 'Inverter welder with cables and holder.', '2500', '10000', 'W'],
            ['G.09', 'Concrete mixer 1 bag', 'Diesel concrete mixer, one bag drum.', '4500', '20000', 'M'],
            ['G.14', 'Scaffolding set (10 frames)', 'Steel frames with braces and boards.', '3000', '15000', 'S'],
            ['G.11', 'Generator 5 kVA', 'Silent petrol generator.', '3500', '15000', 'G'],
        ];
        foreach ($items as [$cat, $title, $desc, $day, $deposit, $prefix]) {
            $id = $this->api($u, 'POST', '/api/v1/me/rental-items', ['category' => $cat, 'title' => $title, 'description' => $desc, 'district' => 'LK-12',
                'rate_day' => $day, 'deposit' => $deposit, 'charges_note' => 'Late return: one day rate per day.', 'delivery' => true])['id'];
            $this->api($u, 'POST', "/api/v1/me/rental-items/{$id}/units", ['code' => $prefix.'-01']);
            $this->api($u, 'POST', "/api/v1/me/rental-items/{$id}/publish", ['published' => true]);
        }
    }

    private function property(): void
    {
        $u = $this->person('+94700009006', 'Demo Ja-Ela Warehouses', 'PROPERTY_PROVIDER');
        $staff = $this->demoStaff();
        $listings = [
            ['Warehouse near Ja-Ela junction', 'Clear-span warehouse with two loading bays and a wide road.', 'Ja-Ela', 7.0934, 79.9932, '12000', '450000', '900000'],
            ['Small storage unit, Wattala', 'Lockable storage unit with roller shutter, good for tools and materials.', 'Wattala', 6.9897, 79.8919, '1500', '65000', '130000'],
        ];
        foreach ($listings as [$title, $desc, $town, $lat, $lng, $area, $rent, $deposit]) {
            $id = $this->api($u, 'POST', '/api/v1/me/property-listings', ['category' => 'J.01', 'for_rent' => true, 'for_lease' => true, 'title' => $title,
                'description' => $desc, 'district' => 'LK-12', 'town' => $town, 'lat' => $lat, 'lng' => $lng, 'exact_address' => 'Demo address, '.$town,
                'floor_area' => $area, 'available_from' => now('Asia/Colombo')->addDays(14)->toDateString(), 'price_period' => 'month', 'rent' => $rent, 'deposit' => $deposit])['id'];
            $this->api($u, 'POST', "/api/v1/me/property-listings/{$id}/submit", []);
            app(PropertyService::class)->moderate($staff, $id, 'approve', null);
        }
    }

    private function employer(): void
    {
        $u = $this->person('+94700009007', 'Demo Lanka Steel Fabricators', 'EMPLOYER');
        $vacancies = [
            ['Steel fabricator (welder)', 'Fabricate and weld structural steel for warehouse projects in our yard.', ['H.01', 'H.02'], 'month', '85000', '110000'],
            ['Roof installer', 'Install roofing sheets and gutters on site with our team.', ['H.04'], 'day', '4500', '5500'],
        ];
        foreach ($vacancies as [$title, $duties, $skills, $basis, $min, $max]) {
            $id = $this->api($u, 'POST', '/api/v1/me/vacancies', ['title' => $title, 'duties' => $duties, 'skills' => $skills, 'district' => 'LK-12', 'town' => 'Ja-Ela',
                'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time', 'pay_basis' => $basis, 'pay_min' => $min, 'pay_max' => $max])['id'];
            $this->api($u, 'POST', "/api/v1/me/vacancies/{$id}/publish", ['no_application_fee' => true]);
        }
    }

    private function labour(): void
    {
        $u = $this->person('+94700009008', 'Demo Skilled Workers', 'LABOUR_PROVIDER');
        foreach ([['Demo worker Saman', ['H.01'], '4500', '700'], ['Demo worker Kamal', ['H.04', 'H.16'], '3800', '600'], ['Demo worker Ravi', ['H.05'], '4200', '650']] as [$name, $skills, $rate, $ot]) {
            $this->api($u, 'POST', '/api/v1/me/labour-workers', ['name' => $name, 'skills' => $skills, 'experience_years' => 6, 'district' => 'LK-12',
                'day_rate' => $rate, 'overtime_rate' => $ot]);
        }
    }

    private function customerRequests(): void
    {
        $u = $this->person('+94700009010', 'Demo customer', 'CUSTOMER');
        $this->api($u, 'POST', '/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate for my house', 'description' => 'Need a 12 ft sliding gate with a motor, powder coated black.',
            'district' => 'LK-12', 'area' => 'Kiribathgoda', 'timing' => 'this_month', 'budget_min' => '150000', 'budget_max' => '250000'], true);
        $this->api($u, 'POST', '/api/v1/requests', ['category' => 'B.03', 'title' => 'Roof leak repair', 'description' => 'Two leaks over the kitchen after the last rain. Asbestos roof.',
            'district' => 'LK-12', 'area' => 'Kadawatha', 'timing' => 'this_week', 'budget_min' => '10000', 'budget_max' => '30000'], true);
    }

    /**
     * One call through the real HTTP API as $user, acting as their personal profile.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function api(User $user, string $method, string $uri, array $body, bool $idempotent = false): array
    {
        $this->tokens[$user->id] ??= app(TokenService::class)->startSession($user, null, null)['access_token'];
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokens[$user->id], 'HTTP_X_ACTOR_ID' => $user->personalActor->id,
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($idempotent) {
            $server['HTTP_IDEMPOTENCY_KEY'] = 'demo-'.Str::random(24);
        }
        $request = Request::create($uri, $method, [], [], [], $server, (string) json_encode($body));
        // A fresh guard per call: the token guard remembers the last user it resolved (one process, many users).
        app('auth')->forgetGuards();
        $kernel = app(HttpKernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        if ($response->getStatusCode() >= 300) {
            throw new RuntimeException("{$method} {$uri} failed with ".$response->getStatusCode().': '.mb_substr((string) $response->getContent(), 0, 400));
        }

        return json_decode((string) $response->getContent(), true) ?? [];
    }
}
