<?php

namespace App\Support\Demo;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\AdjustmentReason;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockTransaction;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\StockPoster;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills an empty company with a month of believable warehouse activity, for client demos.
 *
 * Everything after the master data goes through the app's own API, signed in as the company's
 * own users (each step by someone whose role allows it), so stock, approvals, numbering and the
 * audit log are exactly what real use would produce. It finishes with work waiting for every role.
 * The names, codes and quantities below are demo content, not configuration.
 */
class DemoData
{
    private Customer $customer;

    private Warehouse $warehouse;

    /** @var Collection<int, User> */
    private Collection $users;

    /** @var array<string, Sku> keyed by SKU code */
    private array $skus = [];

    /** @var array<string, Store> keyed by store code */
    private array $stores = [];

    /** @var array<string, Supplier> keyed by supplier code */
    private array $suppliers = [];

    /** @var list<Location> */
    private array $bins = [];

    /** @var array<int, numeric-string> opening unit cost, keyed by SKU id */
    private array $costs = [];

    /** @var array<int, Location> the bin each SKU is kept in, keyed by SKU id */
    private array $homeBin = [];

    private Carbon $today;

    public function __construct(
        private CurrentCustomer $currentCustomer,
        private ApprovalWorkflow $workflow,
        private StockPoster $poster,
    ) {}

    /**
     * @param  callable(string): void  $say  progress messages
     *
     * @throws RuntimeException when the company is not ready for demo data
     */
    public function load(Customer $customer, callable $say): void
    {
        $this->customer = $customer;
        $this->today = now()->startOfDay();

        $this->currentCustomer->runAs($customer->id, function () use ($say): void {
            $this->assertReady();

            // Demo accounts must never email anyone while the demo is built.
            $settings = $this->customer->settings ?? [];
            $this->customer->update(['settings' => [...$settings, 'email_notifications' => false]]);

            try {
                DB::transaction(function () use ($say): void {
                    $say('Master data: units, warehouse and bins, stores, suppliers, products');
                    $this->masterData();
                    $say('A month of history: opening stock, deliveries, store orders, counts, returns');
                    $this->history();
                    $say('Work waiting for each role today');
                    $this->openWork();
                });
            } finally {
                Carbon::setTestNow();
                Auth::forgetGuards();
                $this->customer->update(['settings' => $settings]);
            }
        });
    }

    private function assertReady(): void
    {
        if (StockTransaction::query()->exists()) {
            throw new RuntimeException("{$this->customer->name} already has stock records. Run `php artisan warepro:reset-data` first.");
        }

        $covered = ApprovalRule::query()->where('is_active', true)->pluck('action')->map(fn (ApprovalAction $action) => $action->value)->all();
        $missing = collect(ApprovalAction::cases())->reject(fn (ApprovalAction $action) => in_array($action->value, $covered, true));
        if ($missing->isNotEmpty()) {
            throw new RuntimeException('These actions have no approval rule: '.$missing->map->label()->join(', ').'. Set them up first (Approval rules → Create starter rules).');
        }

        $this->users = User::query()->with('customer')->where('customer_id', $this->customer->id)->where('is_active', true)->get();

        foreach ([Permission::StockRequestsCreate, Permission::ReceivingPerform, Permission::ReceivingCheck, Permission::PickingPerform,
            Permission::PackingVerify, Permission::AdjustmentsRequest, Permission::CountsManage, Permission::CountsPerform] as $permission) {
            $this->actor($permission);
        }
    }

    /**
     * The active user best suited to a job: the one with the permission and the fewest others,
     * so the warehouse staff do floor work and managers approve.
     *
     * @param  list<User>  $except  people who may not do this step (separation of duties)
     */
    private function actor(Permission $permission, array $except = []): User
    {
        $exceptIds = collect($except)->pluck('id')->all();

        return $this->users
            ->reject(fn (User $user) => in_array($user->id, $exceptIds, true))
            ->filter(fn (User $user) => $user->hasPermission($permission))
            ->sortBy(fn (User $user) => count($user->permissionKeys()))
            ->first() ?? throw new RuntimeException("No active user can {$permission->label()}. Run `php artisan db:seed --force` to create the team accounts.");
    }

    private function masterData(): void
    {
        $units = collect([['PC', 'Piece'], ['BOX', 'Box'], ['CTN', 'Carton']])
            ->mapWithKeys(fn (array $unit) => [$unit[0] => UnitOfMeasure::query()->firstOrCreate(['code' => $unit[0]], ['name' => $unit[1]])]);

        foreach ([['DMG', 'Damaged in the warehouse'], ['LOST', 'Lost or missing'], ['FOUND', 'Found stock'], ['DATA', 'Data entry correction']] as [$code, $name]) {
            AdjustmentReason::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $this->warehouse = Warehouse::create(['code' => 'MNL', 'name' => 'Manila distribution centre', 'address' => 'Km 18 West Service Road, Parañaque City']);
        foreach (['A', 'B', 'C'] as $zone) {
            foreach (range(1, 3) as $aisle) {
                foreach (range(1, 4) as $level) {
                    $this->bins[] = $this->warehouse->locations()->create(['code' => sprintf('%s-%02d-%02d', $zone, $aisle, $level), 'zone' => $zone, 'kind' => LocationKind::Bin]);
                }
            }
        }

        foreach ([
            ['ST-MKT', 'Rudy Project Greenbelt 5', 'Greenbelt 5, Ayala Center, Makati City'],
            ['ST-BGC', 'Rudy Project High Street', 'Bonifacio High Street, Taguig City'],
            ['ST-MOA', 'Rudy Project SM Mall of Asia', 'SM Mall of Asia, Pasay City'],
            ['ST-ORT', 'Rudy Project Podium', 'The Podium, Ortigas Center, Mandaluyong City'],
            ['ST-ALB', 'Rudy Project Alabang Town Center', 'Alabang Town Center, Muntinlupa City'],
            ['ST-CEB', 'Rudy Project Ayala Center Cebu', 'Ayala Center Cebu, Cebu City'],
        ] as [$code, $name, $address]) {
            $this->stores[$code] = Store::create(['code' => $code, 'name' => $name, 'address' => $address]);
        }

        foreach ([['SUP-RP', 'Rudy Project S.p.A. (Italy)'], ['SUP-PKG', 'Metro Packaging Supply'], ['SUP-ACC', 'Asia Sports Accessories Trading']] as [$code, $name]) {
            $this->suppliers[$code] = Supplier::create(['code' => $code, 'name' => $name]);
        }

        // [product code, name, description, category, variants [code suffix, colour, size, unit cost]]
        $catalogue = [
            ['RP-HLM-NYTRO', 'Nytro road helmet', 'Aero road cycling helmet with in-mould shell', 'Helmets', [['BLK-M', 'Matte black', 'M', 6800], ['BLK-L', 'Matte black', 'L', 6800], ['WHT-M', 'White', 'M', 6800], ['WHT-L', 'White', 'L', 6800]]],
            ['RP-HLM-VENGER', 'Venger helmet', 'All-round road helmet with ventilation channels', 'Helmets', [['RED-M', 'Red', 'M', 5200], ['BLU-L', 'Blue', 'L', 5200]]],
            ['RP-EYE-DEFENDER', 'Defender sunglasses', 'Sport sunglasses with ImpactX photochromic lens', 'Eyewear', [['BLK', 'Black gloss', null, 7400], ['WHT', 'White gloss', null, 7400], ['ORG', 'Pink fluo', null, 7400]]],
            ['RP-EYE-TRALYX', 'Tralyx sunglasses', 'Wrap-around sport sunglasses, interchangeable lenses', 'Eyewear', [['BLK', 'Black matte', null, 6900], ['YEL', 'Yellow fluo', null, 6900]]],
            ['RP-EYE-SPINSHIELD', 'Spinshield sunglasses', 'Shield lens sunglasses for running and cycling', 'Eyewear', [['GRY', 'Graphite', null, 5900], ['BLU', 'Blue mirror', null, 5900]]],
            ['RP-GLV-SUMMER', 'Summer cycling gloves', 'Fingerless padded gloves', 'Gloves', [['S', 'Black', 'S', 900], ['M', 'Black', 'M', 900], ['L', 'Black', 'L', 900]]],
            ['RP-BTL-750', 'Water bottle 750 ml', 'BPA-free squeeze bottle', 'Accessories', [['CLR', 'Clear', null, 250], ['BLK', 'Black', null, 250]]],
            ['RP-BAG-HELMET', 'Helmet bag', 'Padded carry bag for one helmet', 'Accessories', [['BLK', 'Black', null, 1100]]],
            ['RP-LNS-IMPACTX', 'ImpactX replacement lens', 'Photochromic replacement lens for Defender', 'Spare parts', [['PHC', 'Photochromic', null, 3100]]],
            ['RP-CAP-RUN', 'Running cap', 'Lightweight quick-dry cap', 'Apparel', [['WHT', 'White', null, 600], ['BLK', 'Black', null, 600]]],
            ['RP-HLM-TRIATHLON', 'Wing triathlon helmet', 'Time-trial helmet with visor (pre-order)', 'Helmets', [['BLK-M', 'Black', 'M', 14500]]],
        ];

        foreach ($catalogue as [$code, $name, $description, $category, $variants]) {
            $product = Product::create(['code' => $code, 'name' => $name, 'description' => $description, 'brand' => 'Rudy Project', 'category' => $category]);
            foreach ($variants as [$suffix, $color, $size, $cost]) {
                $skuCode = "{$code}-{$suffix}";
                $sku = $product->skus()->create(['code' => $skuCode, 'color' => $color, 'size' => $size, 'base_uom_id' => $units['PC']->id]);
                $sku->units()->create(['uom_id' => $units['PC']->id, 'factor' => 1, 'barcode' => sprintf('480%010d', crc32($skuCode) % 10000000000)]);
                $sku->units()->create(['uom_id' => $units['BOX']->id, 'factor' => 10, 'barcode' => sprintf('481%010d', crc32($skuCode) % 10000000000)]);
                $this->costs[$sku->id] = (string) $cost;
                $this->skus[$skuCode] = $sku;
            }
        }
    }

    private function history(): void
    {
        $admin = $this->actor(Permission::ImportsRun);

        // Day -30: the opening stock count, as the opening balance import would post it.
        $this->at(30, '08:00');
        Auth::forgetGuards();
        Auth::setUser($admin);
        $adjustments = $this->warehouse->locationOfKind(LocationKind::Adjustment);
        $quantities = [100, 80, 75, 60, 40, 45, 90, 70, 60, 70, 50, 60, 150, 120, 160, 160, 160, 40, 60, 100, 90];
        $index = 0;
        foreach ($this->skus as $code => $sku) {
            if ($code === 'RP-HLM-TRIATHLON-BLK-M') {
                continue; // a pre-order item with no stock yet, so a store request waits for it
            }
            $bin = $this->bins[$index] ?? $this->bins[$index % count($this->bins)];
            $this->homeBin[$sku->id] = $bin;
            $line = new LedgerLine($bin, $sku->id, (string) $quantities[$index % count($quantities)], StockStatus::Available, null, $this->costs[$sku->id]);
            $this->poster->post(StockTransactionType::OpeningBalance, $this->warehouse, [$line, $line->opposite($adjustments)], 'demo-opening-'.$sku->id, null, 'Opening balance');
            $index++;
        }

        $this->delivery(26, 'SUP-RP', ['RP-HLM-NYTRO-BLK-M' => 20, 'RP-HLM-NYTRO-BLK-L' => 20, 'RP-EYE-DEFENDER-BLK' => 30]);
        $this->storeOrder(25, 'ST-MKT', ['RP-HLM-NYTRO-BLK-M' => 6, 'RP-EYE-DEFENDER-BLK' => 8, 'RP-BTL-750-CLR' => 24]);
        $this->storeOrder(23, 'ST-BGC', ['RP-EYE-TRALYX-BLK' => 5, 'RP-GLV-SUMMER-M' => 10, 'RP-CAP-RUN-WHT' => 12]);
        $this->transfer(21, 'RP-BTL-750-CLR', 30);
        $this->storeOrder(19, 'ST-MOA', ['RP-HLM-VENGER-RED-M' => 4, 'RP-EYE-SPINSHIELD-GRY' => 6, 'RP-BAG-HELMET-BLK' => 5]);
        $this->delivery(17, 'SUP-ACC', ['RP-GLV-SUMMER-S' => 40, 'RP-GLV-SUMMER-L' => 40, 'RP-BTL-750-BLK' => 60]);
        $this->storeOrder(15, 'ST-ORT', ['RP-EYE-DEFENDER-WHT' => 6, 'RP-HLM-NYTRO-WHT-M' => 3, 'RP-LNS-IMPACTX-PHC' => 8]);
        $this->adjustment(13, 'RP-EYE-TRALYX-YEL', -1, 'DMG', 'Frame cracked during handling');
        $this->storeOrder(12, 'ST-ALB', ['RP-GLV-SUMMER-L' => 12, 'RP-CAP-RUN-BLK' => 10, 'RP-BTL-750-BLK' => 20]);
        $this->cycleCount(10, 'A');
        $this->storeOrder(9, 'ST-CEB', ['RP-HLM-NYTRO-BLK-L' => 5, 'RP-EYE-DEFENDER-ORG' => 4, 'RP-GLV-SUMMER-S' => 15], shortReceived: ['RP-GLV-SUMMER-S' => 2], settle: true);
        $this->delivery(7, 'SUP-RP', ['RP-EYE-TRALYX-YEL' => 15, 'RP-EYE-SPINSHIELD-BLU' => 15, 'RP-HLM-VENGER-BLU-L' => 10], shortBy: ['RP-HLM-VENGER-BLU-L' => 2]);
        $this->stockReturn(6, 'ST-MKT', 'RP-EYE-DEFENDER-BLK', 2, 'Unopened, customer changed size preference', 'restock');
        $this->storeOrder(5, 'ST-MKT', ['RP-HLM-NYTRO-BLK-M' => 4, 'RP-EYE-DEFENDER-WHT' => 3, 'RP-BTL-750-CLR' => 24]);
        $this->storeOrder(3, 'ST-BGC', ['RP-EYE-SPINSHIELD-BLU' => 4, 'RP-CAP-RUN-WHT' => 10]);
        $this->storeOrder(2, 'ST-MOA', ['RP-GLV-SUMMER-M' => 8, 'RP-EYE-TRALYX-BLK' => 3], shortReceived: ['RP-EYE-TRALYX-BLK' => 1]);
    }

    /**
     * Today's state: something waiting for every role.
     */
    private function openWork(): void
    {
        // Warehouse staff: a request to pick, a delivery to count, stock on the dock to put away.
        $this->storeOrder(0, 'ST-ORT', ['RP-HLM-VENGER-RED-M' => 2, 'RP-EYE-DEFENDER-BLK' => 4, 'RP-BTL-750-BLK' => 12], stopAt: 'allocated', time: '07:40');
        $this->delivery(0, 'SUP-PKG', ['RP-BAG-HELMET-BLK' => 30], stopAt: 'draft', time: '08:05');
        $this->delivery(0, 'SUP-ACC', ['RP-CAP-RUN-BLK' => 40, 'RP-CAP-RUN-WHT' => 40], stopAt: 'on_dock', time: '07:15');

        // Team leader: a delivery to recount and a box to verify.
        $this->delivery(0, 'SUP-RP', ['RP-EYE-DEFENDER-ORG' => 12, 'RP-LNS-IMPACTX-PHC' => 20], stopAt: 'counted', time: '08:30');
        $this->storeOrder(0, 'ST-ALB', ['RP-GLV-SUMMER-S' => 6, 'RP-EYE-TRALYX-YEL' => 2], stopAt: 'sealed', time: '06:50');
        $this->cycleCount(0, 'B', open: true, time: '07:00');

        // Warehouse manager: approvals waiting.
        $this->storeOrder(0, 'ST-CEB', ['RP-HLM-NYTRO-WHT-L' => 4, 'RP-EYE-DEFENDER-WHT' => 4], stopAt: 'pending', time: '09:10');
        $this->adjustment(0, 'RP-BTL-750-CLR', -3, 'DMG', 'Bottles crushed under a carton', open: true, time: '08:45');
        $this->transfer(0, 'RP-GLV-SUMMER-M', 20, open: true, time: '08:20');
        $this->stockReturn(0, 'ST-BGC', 'RP-HLM-NYTRO-BLK-L', 1, 'Scratched shell, box opened', 'damaged', open: true, time: '09:00');

        // Requestor: a delivery on the truck to confirm, and an order waiting for stock.
        $this->storeOrder(1, 'ST-MKT', ['RP-EYE-TRALYX-BLK' => 2, 'RP-GLV-SUMMER-L' => 6], stopAt: 'dispatched', time: '15:30');
        $this->storeOrder(0, 'ST-BGC', ['RP-HLM-TRIATHLON-BLK-M' => 2], stopAt: 'pending_stock', time: '09:20');
    }

    // ---- Processes, each step by the role that does it in real life

    /**
     * A supplier delivery: counted, checked by a second person, put away.
     *
     * @param  array<string, int>  $lines  SKU code => quantity expected
     * @param  array<string, int>  $shortBy  SKU code => units missing from the delivery
     * @param  'draft'|'counted'|'on_dock'|'done'  $stopAt
     */
    private function delivery(int $daysAgo, string $supplier, array $lines, array $shortBy = [], string $stopAt = 'done', string $time = '09:30'): void
    {
        $this->at($daysAgo, $time);
        $receiver = $this->actor(Permission::ReceivingPerform);

        $receipt = $this->api($receiver, 'POST', '/api/receipts', [
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $this->suppliers[$supplier]->id,
            'reference' => 'DR-'.strtoupper(Str::random(6)),
            'lines' => collect($lines)->map(fn (int $quantity, string $code) => [
                'sku_id' => $this->skus[$code]->id, 'uom_id' => $this->skus[$code]->base_uom_id, 'expected_quantity' => $quantity,
            ])->values()->all(),
        ]);
        if ($stopAt === 'draft') {
            return;
        }

        $received = collect($receipt['lines'])->mapWithKeys(fn (array $line) => [$line['id'] => $lines[$line['sku_code']] - ($shortBy[$line['sku_code']] ?? 0)]);

        $this->later(25);
        $this->api($receiver, 'POST', "/api/receipts/{$receipt['id']}/count", ['lines' => $received->map(fn ($quantity) => ['received_quantity' => $quantity])->all()]);
        if ($stopAt === 'counted') {
            return;
        }

        $this->later(20);
        $this->api($this->actor(Permission::ReceivingCheck, [$receiver]), 'POST', "/api/receipts/{$receipt['id']}/check", ['lines' => $received->map(fn ($quantity) => ['checked_quantity' => $quantity])->all()]);
        $this->approveAll('receipt', $receipt['id']);
        if ($stopAt === 'on_dock') {
            return;
        }

        $this->later(40);
        $putter = $this->actor(Permission::PutawayPerform);
        $dock = $this->warehouse->locationOfKind(LocationKind::Dock);
        foreach ($lines as $code => $quantity) {
            $sku = $this->skus[$code];
            $this->api($putter, 'POST', '/api/putaway', [
                'from_location_id' => $dock->id, 'to_location_id' => $this->binFor($sku)->id, 'sku_id' => $sku->id,
                'quantity' => $quantity - ($shortBy[$code] ?? 0), 'idempotency_key' => (string) Str::uuid(),
            ]);
        }
    }

    /**
     * A store's stock request from approval to delivery.
     *
     * @param  array<string, int>  $lines  SKU code => quantity
     * @param  array<string, int>  $shortReceived  SKU code => units the store did not receive
     * @param  'pending'|'pending_stock'|'allocated'|'sealed'|'dispatched'|'delivered'  $stopAt
     */
    private function storeOrder(int $daysAgo, string $store, array $lines, array $shortReceived = [], bool $settle = false, string $stopAt = 'delivered', string $time = '10:00'): void
    {
        $this->at($daysAgo, $time);
        $requester = $this->actor(Permission::StockRequestsCreate);

        $request = $this->api($requester, 'POST', '/api/stock-requests', [
            'warehouse_id' => $this->warehouse->id,
            'store_id' => $this->stores[$store]->id,
            'needed_by' => now()->addDays(3)->toDateString(),
            'lines' => collect($lines)->map(fn (int $quantity, string $code) => ['sku_id' => $this->skus[$code]->id, 'quantity' => $quantity])->values()->all(),
        ]);
        if ($stopAt === 'pending') {
            return;
        }

        $this->later(35);
        $this->approveAll('stock_request', $request['id']);
        if (in_array($stopAt, ['pending_stock', 'allocated'], true)) {
            return;
        }

        $this->later(60);
        $picker = $this->actor(Permission::PickingPerform);
        $request = $this->api($picker, 'GET', "/api/stock-requests/{$request['id']}");
        foreach ($request['lines'] as $line) {
            foreach ($line['picks'] as $pick) {
                $this->api($picker, 'POST', "/api/stock-requests/{$request['id']}/pick", [
                    'pick_id' => $pick['id'], 'scanned_location_id' => $pick['location']['id'], 'scanned_sku_id' => $line['sku']['id'],
                    'quantity' => $pick['quantity'], 'idempotency_key' => (string) Str::uuid(),
                ]);
            }
        }

        $this->later(30);
        $packer = $this->actor(Permission::PackingPerform);
        $request = $this->api($packer, 'POST', "/api/stock-requests/{$request['id']}/packages", [
            'items' => collect($request['lines'])->map(fn (array $line) => ['sku_id' => $line['sku']['id'], 'quantity' => $line['allocated_quantity']])->all(),
        ]);
        if ($stopAt === 'sealed') {
            return;
        }

        $this->later(15);
        $package = $request['packages'][0];
        $this->api($this->actor(Permission::PackingVerify, [$packer]), 'POST', "/api/packages/{$package['id']}/verify", [
            'counts' => collect($package['items'])->mapWithKeys(fn (array $item) => [$item['sku']['id'] => $item['quantity']])->all(),
        ]);

        $this->later(45);
        $this->api($this->actor(Permission::DispatchPerform), 'POST', "/api/stock-requests/{$request['id']}/dispatch", [
            'driver_name' => ['Jun Santos', 'Ramon Dizon', 'Arnel Cruz'][$request['id'] % 3],
            'vehicle_plate' => ['NBC 4821', 'ABQ 7350', 'DAE 1962'][$request['id'] % 3],
        ]);
        if ($stopAt === 'dispatched') {
            return;
        }

        $this->later(150);
        $note = $shortReceived ? 'Box arrived taped open; items counted short' : null;
        $this->api($this->actor(Permission::DeliveriesConfirm), 'POST', "/api/packages/{$package['id']}/receive", [
            'received' => collect($package['items'])->mapWithKeys(fn (array $item) => [$item['id'] => $item['quantity'] - ($shortReceived[$item['sku']['code']] ?? 0)])->all(),
            'note' => $note,
        ]);

        if ($settle) {
            $this->later(90);
            $this->api($this->actor(Permission::AdjustmentsRequest), 'POST', "/api/stock-requests/{$request['id']}/shortfall", ['resend' => true, 'note' => 'Driver confirmed the box was opened in transit']);
            $shortfall = DB::table('delivery_shortfalls')->where('stock_request_id', $request['id'])->latest('id')->value('id');
            $this->approveAll('delivery_shortfall', $shortfall);
        }
    }

    private function transfer(int $daysAgo, string $code, int $quantity, bool $open = false, string $time = '13:00'): void
    {
        $this->at($daysAgo, $time);
        $sku = $this->skus[$code];
        $from = $this->homeBin[$sku->id];
        $to = $this->emptyBin('C');

        $transfer = $this->api($this->actor(Permission::TransfersRequest), 'POST', '/api/transfers', [
            'from_location_id' => $from->id, 'to_location_id' => $to->id, 'sku_id' => $sku->id, 'quantity' => $quantity,
            'note' => 'Move overflow to bulk storage',
        ]);
        if ($open) {
            return;
        }

        $this->later(30);
        $this->approveAll('transfer_request', $transfer['id']);
        $this->later(30);
        $this->api($this->actor(Permission::TransfersPerform), 'POST', "/api/transfers/{$transfer['id']}/perform", [
            'scanned_from_location_id' => $from->id, 'scanned_to_location_id' => $to->id, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function adjustment(int $daysAgo, string $code, int $quantity, string $reason, string $note, bool $open = false, string $time = '14:00'): void
    {
        $this->at($daysAgo, $time);
        $sku = $this->skus[$code];

        $adjustment = $this->api($this->actor(Permission::AdjustmentsRequest), 'POST', '/api/adjustments', [
            'kind' => 'quantity', 'location_id' => $this->homeBin[$sku->id]->id, 'sku_id' => $sku->id, 'quantity' => $quantity,
            'reason_id' => AdjustmentReason::query()->where('code', $reason)->value('id'), 'note' => $note,
        ]);
        if (! $open) {
            $this->later(40);
            $this->approveAll('inventory_adjustment', $adjustment['id']);
        }
    }

    /**
     * A count of one zone that finds what the system expects, so it posts without a variance.
     */
    private function cycleCount(int $daysAgo, string $zone, bool $open = false, string $time = '16:00'): void
    {
        $this->at($daysAgo, $time);
        $count = $this->api($this->actor(Permission::CountsManage), 'POST', '/api/cycle-counts', [
            'warehouse_id' => $this->warehouse->id, 'zone' => $zone, 'note' => "Monthly count of zone {$zone}",
        ]);
        if ($open) {
            return;
        }

        $this->later(60);
        $quantities = collect($count['lines'])->mapWithKeys(fn (array $line) => [$line['id'] => (string) (StockBalance::query()
            ->where('location_id', $line['location']['id'])->where('sku_id', $line['sku']['id'])
            ->where('stock_status', StockStatus::Available)->value('quantity') ?? '0')]);
        $this->api($this->actor(Permission::CountsPerform), 'POST', "/api/cycle-counts/{$count['id']}/count", ['lines' => $quantities->all()]);
        $this->approveAll('cycle_count', $count['id']);
    }

    private function stockReturn(int $daysAgo, string $store, string $code, int $quantity, string $condition, string $disposition, bool $open = false, string $time = '11:00'): void
    {
        $this->at($daysAgo, $time);
        $staff = $this->actor(Permission::ReturnsReceive);

        $return = $this->api($staff, 'POST', '/api/returns', [
            'warehouse_id' => $this->warehouse->id, 'store_id' => $this->stores[$store]->id,
            'lines' => [['sku_id' => $this->skus[$code]->id, 'quantity' => $quantity, 'condition_note' => $condition]],
        ]);
        $this->later(30);
        $this->api($staff, 'POST', "/api/returns/{$return['id']}/disposition", ['dispositions' => [$return['lines'][0]['id'] => $disposition]]);
        if (! $open) {
            $this->later(40);
            $this->approveAll('stock_return', $return['id']);
        }
    }

    // ---- Helpers

    /**
     * Approve every pending step of a document, each by someone allowed to decide it.
     */
    private function approveAll(string $type, int $id): void
    {
        while ($request = ApprovalRequest::query()->with('decisions')->where('approvable_type', $type)->where('approvable_id', $id)->where('status', ApprovalStatus::Pending)->first()) {
            $approver = $this->users->first(fn (User $user) => $this->workflow->canDecide($user, $request))
                ?? throw new RuntimeException("Nobody can approve {$request->summary}. Check the approval rules' roles.");
            $this->api($approver, 'POST', "/api/approvals/{$request->id}/decide", ['approve' => true]);
        }
    }

    /**
     * Call the app's own API as a user, the way the screens do.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> the response's `data`
     */
    private function api(User $user, string $method, string $uri, array $data = []): array
    {
        Auth::forgetGuards();
        Auth::guard('web')->setUser($user);

        $response = app(HttpKernel::class)->handle(Request::create($uri, $method, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $method === 'GET' ? null : json_encode($data)));

        $body = json_decode((string) $response->getContent(), true);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("{$method} {$uri} as {$user->email} failed ({$response->getStatusCode()}): ".($body['message'] ?? $response->getContent()));
        }

        return $body['data'] ?? [];
    }

    private function at(int $daysAgo, string $time): void
    {
        Carbon::setTestNow($this->today->copy()->subDays($daysAgo)->setTimeFromTimeString($time));
    }

    private function later(int $minutes): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
    }

    /**
     * The bin a SKU is kept in; new SKUs get the next empty bin.
     */
    private function binFor(Sku $sku): Location
    {
        return $this->homeBin[$sku->id] ??= $this->emptyBin('B');
    }

    private function emptyBin(string $zone): Location
    {
        $used = collect($this->homeBin)->pluck('id')->merge(StockBalance::query()->where('quantity', '>', 0)->pluck('location_id'))->all();

        return collect($this->bins)->first(fn (Location $bin) => $bin->zone === $zone && ! in_array($bin->id, $used, true))
            ?? collect($this->bins)->first(fn (Location $bin) => ! in_array($bin->id, $used, true))
            ?? throw new RuntimeException('No empty bin left for the demo.');
    }
}
