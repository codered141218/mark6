<?php
namespace App\Services;

use App\Core\DB;
use App\Services\Finance\Partners;

/** Creates the default data for a new installation, and optional sample catalogs. Safe to run more than once. */
class Seeder
{
    public static function base(string $adminPassword = 'admin123', string $adminPin = '1234'): void
    {
        DB::transaction(function () use ($adminPassword, $adminPin) {
            foreach (Settings::DEFAULTS as $k => $v) {
                if (DB::value('SELECT COUNT(*) FROM settings WHERE "key" = ?', [$k]) == 0) Settings::set($k, $v);
            }
            Ledger::seedAccounts();

            foreach (Permissions::defaultRoles() as $r) {
                if (!DB::value('SELECT id FROM roles WHERE name = ?', [$r['name']])) {
                    DB::insert('roles', ['name' => $r['name'], 'description' => $r['description'],
                        'permissions' => json_encode($r['permissions']), 'is_system' => $r['is_system'] ?? 0]);
                }
            }
            if (!DB::value('SELECT id FROM users LIMIT 1')) {
                DB::insert('users', [
                    'username' => 'admin', 'full_name' => 'System Administrator',
                    'password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT), 'pin_hash' => password_hash($adminPin, PASSWORD_DEFAULT),
                    'role_id' => (int) DB::value("SELECT id FROM roles WHERE name = 'Administrator'"), 'active' => 1, 'created_at' => now(),
                ]);
            }

            $uoms = [['Piece', 'pc'], ['Tablet', 'tab'], ['Capsule', 'cap'], ['Sachet', 'sachet'], ['Ampule', 'amp'], ['Vial', 'vial'], ['Bottle', 'btl'],
                ['Box', 'box'], ['Pack', 'pack'], ['Can', 'can'], ['Case', 'case'], ['Sack', 'sack'], ['Bag', 'bag'], ['Dozen', 'doz'], ['Set', 'set'], ['Pair', 'pair'],
                ['Roll', 'roll'], ['Kilogram', 'kg'], ['Gram', 'g'], ['Liter', 'L'], ['Milliliter', 'ml'], ['Gallon', 'gal'], ['Meter', 'm'], ['Foot', 'ft'], ['Sheet', 'sheet'], ['Tray', 'tray']];
            foreach ($uoms as [$name, $abbr]) {
                if (!DB::value('SELECT id FROM uoms WHERE abbr = ?', [$abbr])) DB::insert('uoms', ['name' => $name, 'abbr' => $abbr]);
            }
            foreach ([['kg', 'g', 1000], ['L', 'ml', 1000], ['gal', 'L', 3.785], ['doz', 'pc', 12], ['m', 'ft', 3.2808]] as [$f, $t, $factor]) {
                $from = self::uom($f); $to = self::uom($t);
                DB::run('INSERT INTO uom_conversions (from_uom_id, to_uom_id, factor) VALUES (?, ?, ?) ON CONFLICT (from_uom_id, to_uom_id) DO NOTHING', [$from, $to, $factor]);
            }
        });
    }

    private static function uom(string $abbr): int
    {
        return (int) DB::value('SELECT id FROM uoms WHERE abbr = ?', [$abbr]);
    }

    /**
     * Sample catalog for a business type (pharmacy | grocery | hardware): categories, items with pack units and barcodes,
     * suppliers, customers, employees and an opening stock-in document (lot numbers and expiry dates for lot-tracked items).
     */
    public static function sample(string $kind): void
    {
        if (DB::value('SELECT id FROM items LIMIT 1')) return;
        $data = match ($kind) {
            'pharmacy' => self::pharmacy(),
            'grocery' => self::grocery(),
            'hardware' => self::hardware(),
            'motoparts' => self::motoparts(),
            default => null,
        };
        if (!$data) return;
        DB::transaction(function () use ($data, $kind) {
            foreach ($data['settings'] as $k => $v) Settings::set($k, $v);
            $cats = [];
            foreach ($data['categories'] as $i => [$key, $name, $color]) {
                $cats[$key] = DB::insert('categories', ['name' => $name, 'color' => $color, 'sort_order' => $i + 1, 'active' => 1]);
            }
            $suppliers = [];
            foreach ($data['suppliers'] as [$name, $terms]) $suppliers[] = Partners::save('suppliers', ['name' => $name, 'terms_days' => $terms]);
            foreach ($data['customers'] as [$name, $terms, $limit]) Partners::save('customers', ['name' => $name, 'terms_days' => $terms, 'credit_limit' => $limit]);
            foreach ($data['employees'] as $i => [$name, $position]) {
                DB::insert('employees', ['emp_no' => Sequence::next('EMP', 'EMP', 3), 'full_name' => $name, 'position' => $position, 'department' => 'Store', 'active' => 1, 'date_hired' => add_days(today(), -400 + $i * 100)]);
            }

            $n = 1;
            $opening = [];
            foreach ($data['items'] as $it) {
                $uoms = [];
                foreach ($it['packs'] ?? [] as [$abbr, $factor, $price, $barcode]) $uoms[] = ['uom_id' => self::uom($abbr), 'factor' => $factor, 'price' => $price, 'barcode' => $barcode];
                $id = Items::create([
                    'sku' => sprintf('%s%04d', $data['sku_prefix'], $n++), 'name' => $it['name'], 'generic_name' => $it['generic'] ?? null, 'brand' => $it['brand'] ?? null,
                    'category_id' => $cats[$it['cat']], 'item_type' => $it['type'] ?? 'product', 'base_uom_id' => self::uom($it['uom']),
                    'price' => $it['price'], 'wholesale_price' => $it['wprice'] ?? null, 'wholesale_min_qty' => $it['wmin'] ?? null, 'avg_cost' => $it['cost'] ?? 0,
                    'reorder_point' => $it['rop'] ?? 0, 'reorder_qty' => $it['roq'] ?? 0, 'sellable' => 1, 'active' => 1,
                    'vat_exempt' => $it['exempt'] ?? 0, 'rx_required' => $it['rx'] ?? 0, 'track_batches' => $it['lots'] ?? 0,
                    'barcode' => $it['barcode'] ?? null, 'plu' => $it['plu'] ?? null, 'uoms' => $uoms,
                ]);
                foreach ($it['stock'] ?? [] as [$qty, $batchNo, $expiryDays]) {
                    $opening[] = ['item_id' => $id, 'qty' => $qty, 'unit_cost' => $it['cost'] ?? 0, 'batch_no' => $batchNo, 'expiry_date' => $expiryDays === null ? '' : add_days(today(), $expiryDays)];
                }
            }
            Sequence::bump('SKU', 'SKU', 5, 1);
            if ($opening) {
                InventoryDocs::create('RECEIVE', ['doc_date' => isset($data['opening_days']) ? add_days(today(), -$data['opening_days']) : today(), 'payment_mode' => 'opening', 'supplier_id' => $suppliers[0] ?? null,
                    'notes' => 'Opening stock (sample data)', 'post' => 1, 'lines' => $opening]);
            }
            Audit::log('seed', 'sample', null, $kind);
        });
        ItemImages::attachSamplePictures();
        if (!empty($data['history'])) self::salesHistory($data['history']);
    }

    // ------------------------------------------------------------------ sample catalogs
    private static function pharmacy(): array
    {
        $rx = ['rx' => 1, 'lots' => 1];
        $otc = ['lots' => 1];
        return [
            'sku_prefix' => 'PH', 'settings' => ['business_name' => 'Botika ni Aling Nena', 'business_type' => 'pharmacy', 'receipt_title' => 'SALES INVOICE'],
            'categories' => [['rx', 'Prescription Medicines', '#b91c1c'], ['otc', 'OTC Medicines', '#1d4ed8'], ['vit', 'Vitamins & Supplements', '#15803d'],
                ['care', 'Personal Care', '#7c3aed'], ['supplies', 'Medical Supplies', '#0f766e'], ['baby', 'Baby Care', '#db2777'], ['svc', 'Services', '#6b7280']],
            'suppliers' => [['Zuellig Pharma Corp.', 30], ['Metro Drug Distribution', 15], ['Unilab Distributor (Mercury Drug Dist.)', 30]],
            'customers' => [['Barangay Health Center (charge account)', 30, 20000], ['Dr. Reyes Clinic', 15, 10000]],
            'employees' => [['Maria Santos', 'Pharmacist'], ['Juan Dela Cruz', 'Pharmacy Assistant']],
            'items' => [
                ['name' => 'Biogesic 500mg', 'generic' => 'Paracetamol', 'brand' => 'Unilab', 'cat' => 'otc', 'uom' => 'tab', 'price' => 5.50, 'cost' => 3.20, 'rop' => 200, 'roq' => 1000,
                    'barcode' => '4800016101014', 'packs' => [['box', 100, 500.00, '14800016101011']], 'stock' => [[600, 'BG2409A', 540], [300, 'BG2501B', 25]]] + $otc,
                ['name' => 'Neozep Forte', 'generic' => 'Phenylephrine + Chlorphenamine + Paracetamol', 'brand' => 'Unilab', 'cat' => 'otc', 'uom' => 'tab', 'price' => 7.00, 'cost' => 4.10, 'rop' => 100, 'roq' => 500,
                    'barcode' => '4800016102028', 'packs' => [['box', 100, 650.00, null]], 'stock' => [[400, 'NZ2410', 420]]] + $otc,
                ['name' => 'Bioflu', 'generic' => 'Phenylephrine + Chlorphenamine + Paracetamol', 'brand' => 'Unilab', 'cat' => 'otc', 'uom' => 'tab', 'price' => 8.00, 'cost' => 4.80, 'rop' => 100, 'roq' => 500,
                    'barcode' => '4800016103032', 'stock' => [[300, 'BF2411', 380]]] + $otc,
                ['name' => 'Cetirizine 10mg', 'generic' => 'Cetirizine', 'brand' => 'RiteMed', 'cat' => 'otc', 'uom' => 'tab', 'price' => 9.00, 'cost' => 5.00, 'rop' => 100, 'roq' => 300,
                    'stock' => [[250, 'CT2408', 300]]] + $otc,
                ['name' => 'Mefenamic Acid 500mg', 'generic' => 'Mefenamic acid', 'brand' => 'Dolfenal', 'cat' => 'otc', 'uom' => 'tab', 'price' => 6.00, 'cost' => 3.50, 'rop' => 100, 'roq' => 500,
                    'stock' => [[500, 'MF2412', 600]]] + $otc,
                ['name' => 'Loperamide 2mg', 'generic' => 'Loperamide', 'brand' => 'Diatabs', 'cat' => 'otc', 'uom' => 'cap', 'price' => 7.50, 'cost' => 4.20, 'rop' => 50, 'roq' => 200,
                    'stock' => [[150, 'LP2407', -10]]] + $otc,
                ['name' => 'Kremil-S', 'generic' => 'Aluminum hydroxide + Magnesium hydroxide + Simethicone', 'brand' => 'Unilab', 'cat' => 'otc', 'uom' => 'tab', 'price' => 8.50, 'cost' => 5.10, 'rop' => 60, 'roq' => 200,
                    'stock' => [[200, 'KS2502', 700]]] + $otc,
                ['name' => 'Amoxicillin 500mg', 'generic' => 'Amoxicillin', 'brand' => 'RiteMed', 'cat' => 'rx', 'uom' => 'cap', 'price' => 8.50, 'cost' => 4.90, 'rop' => 200, 'roq' => 1000,
                    'barcode' => '4806500001011', 'packs' => [['box', 100, 800.00, '14806500001018']], 'stock' => [[800, 'AMX2409', 450], [200, 'AMX2403', 60]]] + $rx,
                ['name' => 'Co-Amoxiclav 625mg', 'generic' => 'Amoxicillin + Clavulanic acid', 'brand' => 'Augmentin', 'cat' => 'rx', 'uom' => 'tab', 'price' => 68.00, 'cost' => 45.00, 'rop' => 30, 'roq' => 100,
                    'stock' => [[90, 'AUG2410', 500]]] + $rx,
                ['name' => 'Losartan 50mg', 'generic' => 'Losartan potassium', 'brand' => 'RiteMed', 'cat' => 'rx', 'uom' => 'tab', 'price' => 12.00, 'cost' => 6.80, 'rop' => 200, 'roq' => 600,
                    'exempt' => 1, 'stock' => [[600, 'LS2411', 650]]] + $rx,
                ['name' => 'Amlodipine 10mg', 'generic' => 'Amlodipine besilate', 'brand' => 'Norvasc', 'cat' => 'rx', 'uom' => 'tab', 'price' => 15.00, 'cost' => 8.50, 'rop' => 200, 'roq' => 600,
                    'exempt' => 1, 'stock' => [[400, 'AM2412', 720]]] + $rx,
                ['name' => 'Metformin 500mg', 'generic' => 'Metformin HCl', 'brand' => 'Glucophage', 'cat' => 'rx', 'uom' => 'tab', 'price' => 4.50, 'cost' => 2.40, 'rop' => 300, 'roq' => 1000,
                    'exempt' => 1, 'stock' => [[1000, 'MT2501', 800]]] + $rx,
                ['name' => 'Atorvastatin 20mg', 'generic' => 'Atorvastatin calcium', 'brand' => 'Lipitor', 'cat' => 'rx', 'uom' => 'tab', 'price' => 32.00, 'cost' => 19.00, 'rop' => 60, 'roq' => 300,
                    'exempt' => 1, 'stock' => [[200, 'AT2409', 560]]] + $rx,
                ['name' => 'Salbutamol 2mg', 'generic' => 'Salbutamol', 'brand' => 'Ventolin', 'cat' => 'rx', 'uom' => 'tab', 'price' => 6.50, 'cost' => 3.60, 'rop' => 100, 'roq' => 300,
                    'stock' => [[300, 'SB2408', 400]]] + $rx,
                ['name' => 'Enervon', 'generic' => 'Multivitamins + Vitamin C', 'brand' => 'Unilab', 'cat' => 'vit', 'uom' => 'tab', 'price' => 9.00, 'cost' => 5.60, 'rop' => 100, 'roq' => 300,
                    'packs' => [['box', 100, 850.00, null]], 'stock' => [[300, 'EN2412', 600]]] + $otc,
                ['name' => 'Ascorbic Acid 500mg', 'generic' => 'Vitamin C', 'brand' => 'Cecon', 'cat' => 'vit', 'uom' => 'tab', 'price' => 4.00, 'cost' => 2.20, 'rop' => 200, 'roq' => 1000,
                    'stock' => [[800, 'AA2502', 730]]] + $otc,
                ['name' => 'Centrum Advance', 'generic' => 'Multivitamins + Minerals', 'brand' => 'Centrum', 'cat' => 'vit', 'uom' => 'tab', 'price' => 16.00, 'cost' => 10.50, 'rop' => 60, 'roq' => 200,
                    'stock' => [[120, 'CA2410', 500]]] + $otc,
                ['name' => 'Betadine 10% Solution 60ml', 'generic' => 'Povidone-iodine', 'brand' => 'Betadine', 'cat' => 'supplies', 'uom' => 'btl', 'price' => 95.00, 'cost' => 62.00, 'rop' => 6, 'roq' => 24,
                    'barcode' => '4801981110012', 'stock' => [[24, 'BT2409', 900]]] + $otc,
                ['name' => 'Isopropyl Alcohol 70% 500ml', 'brand' => 'Green Cross', 'cat' => 'supplies', 'uom' => 'btl', 'price' => 85.00, 'cost' => 55.00, 'rop' => 12, 'roq' => 48,
                    'barcode' => '4800888118011', 'packs' => [['case', 24, 1920.00, '14800888118018']], 'stock' => [[48, null, null]]],
                ['name' => 'Face Mask 3-ply', 'cat' => 'supplies', 'uom' => 'pc', 'price' => 3.00, 'cost' => 1.20, 'rop' => 200, 'roq' => 1000,
                    'packs' => [['box', 50, 120.00, '4809999000050']], 'stock' => [[1500, null, null]]],
                ['name' => 'Cotton Balls 50g', 'cat' => 'supplies', 'uom' => 'pack', 'price' => 38.00, 'cost' => 22.00, 'rop' => 10, 'roq' => 48, 'stock' => [[40, null, null]]],
                ['name' => 'Digital Thermometer', 'brand' => 'Omron', 'cat' => 'supplies', 'uom' => 'pc', 'price' => 220.00, 'cost' => 150.00, 'rop' => 3, 'roq' => 10, 'stock' => [[8, null, null]]],
                ['name' => 'Safeguard Soap 135g', 'brand' => 'P&G', 'cat' => 'care', 'uom' => 'pc', 'price' => 52.00, 'cost' => 41.00, 'rop' => 24, 'roq' => 72,
                    'barcode' => '4902430450010', 'stock' => [[60, null, null]]],
                ['name' => 'Colgate Toothpaste 150g', 'brand' => 'Colgate', 'cat' => 'care', 'uom' => 'pc', 'price' => 98.00, 'cost' => 76.00, 'rop' => 12, 'roq' => 48, 'stock' => [[30, null, null]]],
                ['name' => 'Pampers Baby Dry Medium', 'brand' => 'Pampers', 'cat' => 'baby', 'uom' => 'pc', 'price' => 12.00, 'cost' => 8.90, 'rop' => 50, 'roq' => 200,
                    'packs' => [['pack', 30, 330.00, '4902430470001']], 'stock' => [[180, null, null]]],
                ['name' => 'Lactum 6+ 900g', 'brand' => 'Wyeth', 'cat' => 'baby', 'uom' => 'can', 'price' => 560.00, 'cost' => 455.00, 'rop' => 3, 'roq' => 12, 'lots' => 1,
                    'stock' => [[10, 'LC2503', 400]]],
                ['name' => 'Blood Pressure Check', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 30.00],
                ['name' => 'Delivery Fee', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 50.00],
            ],
        ];
    }

    private static function grocery(): array
    {
        return [
            'sku_prefix' => 'GR', 'settings' => ['business_name' => 'Aling Baby Minimart', 'business_type' => 'grocery', 'scale_barcode_prefix' => '2', 'receipt_title' => 'SALES INVOICE'],
            'categories' => [['bev', 'Beverages', '#1d4ed8'], ['canned', 'Canned Goods', '#b45309'], ['rice', 'Rice & Grains', '#a16207'], ['snacks', 'Snacks & Biscuits', '#db2777'],
                ['dairy', 'Dairy, Eggs & Frozen', '#0f766e'], ['produce', 'Fresh Produce (per kg)', '#15803d'], ['house', 'Household', '#6b7280'], ['care', 'Personal Care', '#7c3aed']],
            'suppliers' => [['Puregold Wholesale Club', 0], ['San Miguel Distributor', 15], ['Coca-Cola Beverages PH', 7], ['NFA Rice Dealer', 0]],
            'customers' => [['Carinderia ni Aling Rosa (listahan)', 15, 5000], ['Sari-sari Store ni Mang Tonyo', 7, 3000]],
            'employees' => [['Rosa Mendoza', 'Cashier'], ['Pedro Bautista', 'Bagger / Stock boy']],
            'items' => [
                ['name' => 'Coke 1.5L', 'brand' => 'Coca-Cola', 'cat' => 'bev', 'uom' => 'btl', 'price' => 75.00, 'cost' => 58.00, 'rop' => 12, 'roq' => 48,
                    'barcode' => '4801981100013', 'packs' => [['case', 12, 860.00, '14801981100010']], 'stock' => [[60, null, null]]],
                ['name' => 'Coke in Can 330ml', 'brand' => 'Coca-Cola', 'cat' => 'bev', 'uom' => 'can', 'price' => 32.00, 'cost' => 24.00, 'rop' => 24, 'roq' => 96,
                    'barcode' => '4801981100020', 'packs' => [['case', 24, 720.00, null]], 'stock' => [[96, null, null]]],
                ['name' => 'Bottled Water 500ml', 'brand' => 'Wilkins', 'cat' => 'bev', 'uom' => 'btl', 'price' => 18.00, 'cost' => 11.50, 'rop' => 24, 'roq' => 96,
                    'barcode' => '4801981100037', 'packs' => [['case', 24, 400.00, '14801981100034']], 'stock' => [[120, null, null]]],
                ['name' => 'San Miguel Pale Pilsen 320ml', 'brand' => 'San Miguel', 'cat' => 'bev', 'uom' => 'btl', 'price' => 65.00, 'cost' => 50.00, 'rop' => 24, 'roq' => 72,
                    'packs' => [['case', 24, 1500.00, null]], 'stock' => [[72, null, null]]],
                ['name' => 'Nescafe 3-in-1 Original', 'brand' => 'Nestle', 'cat' => 'bev', 'uom' => 'sachet', 'price' => 8.00, 'cost' => 6.20, 'rop' => 60, 'roq' => 300,
                    'packs' => [['pack', 30, 225.00, '4800361001014']], 'stock' => [[300, null, null]]],
                ['name' => '555 Sardines Tomato 155g', 'brand' => '555', 'cat' => 'canned', 'uom' => 'can', 'price' => 24.00, 'cost' => 18.50, 'rop' => 48, 'roq' => 200, 'lots' => 1,
                    'wprice' => 22.50, 'wmin' => 24, 'barcode' => '4800194111016', 'packs' => [['case', 100, 2200.00, null]], 'stock' => [[200, 'S2409', 540]]],
                ['name' => 'Argentina Corned Beef 175g', 'brand' => 'Argentina', 'cat' => 'canned', 'uom' => 'can', 'price' => 42.00, 'cost' => 34.00, 'rop' => 24, 'roq' => 96, 'lots' => 1,
                    'barcode' => '4800194222019', 'stock' => [[96, 'CB2410', 700]]],
                ['name' => 'Century Tuna Flakes in Oil 155g', 'brand' => 'Century', 'cat' => 'canned', 'uom' => 'can', 'price' => 38.00, 'cost' => 30.00, 'rop' => 24, 'roq' => 96, 'lots' => 1,
                    'barcode' => '4800194333012', 'stock' => [[72, 'CT2411', 600]]],
                ['name' => 'Lucky Me Pancit Canton Original', 'brand' => 'Lucky Me', 'cat' => 'snacks', 'uom' => 'pc', 'price' => 16.00, 'cost' => 12.50, 'rop' => 48, 'roq' => 240, 'lots' => 1,
                    'wprice' => 15.00, 'wmin' => 24, 'barcode' => '4807770270017', 'packs' => [['case', 72, 1050.00, null]], 'stock' => [[216, 'LM2412', 150]]],
                ['name' => 'Skyflakes Crackers 25g', 'brand' => 'M.Y. San', 'cat' => 'snacks', 'uom' => 'pack', 'price' => 9.00, 'cost' => 7.00, 'rop' => 30, 'roq' => 100,
                    'barcode' => '4800016644016', 'stock' => [[100, null, null]]],
                ['name' => 'Piattos Cheese 85g', 'brand' => 'Jack n Jill', 'cat' => 'snacks', 'uom' => 'pack', 'price' => 42.00, 'cost' => 34.00, 'rop' => 12, 'roq' => 48,
                    'barcode' => '4800016555015', 'stock' => [[36, null, null]]],
                ['name' => 'Rice Sinandomeng (per kg)', 'cat' => 'rice', 'uom' => 'kg', 'price' => 58.00, 'cost' => 49.00, 'rop' => 50, 'roq' => 150,
                    'wprice' => 55.00, 'wmin' => 25, 'plu' => '00101', 'packs' => [['sack', 25, 1375.00, null], ['sack', 50, 0, null]], 'stock' => [[300, null, null]]],
                ['name' => 'Rice Dinorado (per kg)', 'cat' => 'rice', 'uom' => 'kg', 'price' => 65.00, 'cost' => 55.00, 'rop' => 50, 'roq' => 150,
                    'wprice' => 62.00, 'wmin' => 25, 'plu' => '00102', 'stock' => [[150, null, null]]],
                ['name' => 'Sugar White (per kg)', 'cat' => 'rice', 'uom' => 'kg', 'price' => 85.00, 'cost' => 72.00, 'rop' => 20, 'roq' => 50, 'plu' => '00110', 'stock' => [[50, null, null]]],
                ['name' => 'Eggs Medium', 'cat' => 'dairy', 'uom' => 'pc', 'price' => 9.00, 'cost' => 7.50, 'rop' => 60, 'roq' => 360, 'lots' => 1,
                    'packs' => [['tray', 30, 255.00, null], ['doz', 12, 105.00, null]], 'stock' => [[360, 'EG-WK42', 21]]],
                ['name' => 'Bear Brand Powdered Milk 320g', 'brand' => 'Nestle', 'cat' => 'dairy', 'uom' => 'pack', 'price' => 165.00, 'cost' => 138.00, 'rop' => 12, 'roq' => 48, 'lots' => 1,
                    'barcode' => '4800361111010', 'stock' => [[36, 'BB2410', 365]]],
                ['name' => 'Magnolia Fresh Milk 1L', 'brand' => 'Magnolia', 'cat' => 'dairy', 'uom' => 'pc', 'price' => 112.00, 'cost' => 92.00, 'rop' => 6, 'roq' => 24, 'lots' => 1,
                    'barcode' => '4800888222013', 'stock' => [[24, 'MF1019', 12]]],
                ['name' => 'Banana Lakatan (per kg)', 'cat' => 'produce', 'uom' => 'kg', 'price' => 90.00, 'cost' => 65.00, 'plu' => '00201', 'stock' => [[30, null, null]]],
                ['name' => 'Red Onion (per kg)', 'cat' => 'produce', 'uom' => 'kg', 'price' => 160.00, 'cost' => 125.00, 'plu' => '00202', 'stock' => [[20, null, null]]],
                ['name' => 'Tomato (per kg)', 'cat' => 'produce', 'uom' => 'kg', 'price' => 80.00, 'cost' => 55.00, 'plu' => '00203', 'stock' => [[15, null, null]]],
                ['name' => 'Tide Powder 1kg', 'brand' => 'P&G', 'cat' => 'house', 'uom' => 'pack', 'price' => 140.00, 'cost' => 118.00, 'rop' => 12, 'roq' => 36,
                    'barcode' => '4902430333016', 'stock' => [[36, null, null]]],
                ['name' => 'Joy Dishwashing Liquid 250ml', 'brand' => 'P&G', 'cat' => 'house', 'uom' => 'btl', 'price' => 45.00, 'cost' => 36.00, 'rop' => 12, 'roq' => 48,
                    'barcode' => '4902430444013', 'stock' => [[48, null, null]]],
                ['name' => 'Safeguard Soap 135g', 'brand' => 'P&G', 'cat' => 'care', 'uom' => 'pc', 'price' => 52.00, 'cost' => 41.00, 'rop' => 24, 'roq' => 72,
                    'barcode' => '4902430450010', 'stock' => [[72, null, null]]],
                ['name' => 'Plastic Bag (per pc)', 'cat' => 'house', 'uom' => 'pc', 'type' => 'service', 'price' => 2.00],
            ],
        ];
    }

    private static function hardware(): array
    {
        return [
            'sku_prefix' => 'HW', 'settings' => ['business_name' => 'Mang Kanor Hardware & Construction Supply', 'business_type' => 'hardware', 'receipt_title' => 'SALES INVOICE'],
            'categories' => [['elec', 'Electrical', '#b45309'], ['plumb', 'Plumbing', '#1d4ed8'], ['paint', 'Paint & Finishing', '#db2777'], ['tools', 'Tools', '#374151'],
                ['fast', 'Nails, Screws & Fasteners', '#6b7280'], ['build', 'Cement, Steel & Lumber', '#a16207'], ['svc', 'Services', '#15803d']],
            'suppliers' => [['Wilcon Depot Trading', 30], ['Republic Cement Dealer', 15], ['Boysen Paints Distributor', 30], ['Divisoria Hardware Supply', 0]],
            'customers' => [['JRB Construction (charge account)', 30, 100000], ['Brgy. San Isidro Projects', 45, 50000]],
            'employees' => [['Kanor Villanueva Jr.', 'Store Supervisor'], ['Lito Ramos', 'Helper / Delivery']],
            'items' => [
                ['name' => 'Portland Cement 40kg', 'brand' => 'Republic', 'cat' => 'build', 'uom' => 'bag', 'price' => 265.00, 'cost' => 232.00, 'rop' => 50, 'roq' => 200,
                    'wprice' => 255.00, 'wmin' => 50, 'stock' => [[180, null, null]]],
                ['name' => 'Deformed Steel Bar 10mm x 6m', 'cat' => 'build', 'uom' => 'pc', 'price' => 215.00, 'cost' => 185.00, 'rop' => 30, 'roq' => 100, 'wprice' => 205.00, 'wmin' => 50, 'stock' => [[120, null, null]]],
                ['name' => 'Deformed Steel Bar 12mm x 6m', 'cat' => 'build', 'uom' => 'pc', 'price' => 310.00, 'cost' => 268.00, 'rop' => 30, 'roq' => 100, 'stock' => [[80, null, null]]],
                ['name' => 'Concrete Hollow Block 4"', 'cat' => 'build', 'uom' => 'pc', 'price' => 16.00, 'cost' => 12.50, 'rop' => 200, 'roq' => 1000, 'wprice' => 15.00, 'wmin' => 100, 'stock' => [[800, null, null]]],
                ['name' => 'Marine Plywood 1/2" 4x8', 'cat' => 'build', 'uom' => 'sheet', 'price' => 980.00, 'cost' => 840.00, 'rop' => 10, 'roq' => 30, 'stock' => [[25, null, null]]],
                ['name' => 'Washed Sand (per cu.m)', 'cat' => 'build', 'uom' => 'pc', 'price' => 1400.00, 'cost' => 1100.00, 'stock' => [[6, null, null]]],
                ['name' => 'Common Wire Nail 2" (per kg)', 'cat' => 'fast', 'uom' => 'kg', 'price' => 95.00, 'cost' => 72.00, 'rop' => 20, 'roq' => 50, 'wprice' => 88.00, 'wmin' => 10,
                    'packs' => [['box', 25, 2200.00, null]], 'stock' => [[75, null, null]]],
                ['name' => 'Common Wire Nail 4" (per kg)', 'cat' => 'fast', 'uom' => 'kg', 'price' => 92.00, 'cost' => 70.00, 'rop' => 20, 'roq' => 50, 'stock' => [[50, null, null]]],
                ['name' => 'Concrete Nail 3"', 'cat' => 'fast', 'uom' => 'kg', 'price' => 160.00, 'cost' => 125.00, 'rop' => 5, 'roq' => 20, 'stock' => [[15, null, null]]],
                ['name' => 'Tox Screw 8x1-1/2"', 'cat' => 'fast', 'uom' => 'pc', 'price' => 2.50, 'cost' => 1.40, 'rop' => 200, 'roq' => 1000, 'packs' => [['box', 100, 220.00, null]], 'stock' => [[1500, null, null]]],
                ['name' => 'THHN Wire 2.0mm² (per meter)', 'brand' => 'Phelps Dodge', 'cat' => 'elec', 'uom' => 'm', 'price' => 28.00, 'cost' => 21.50, 'rop' => 100, 'roq' => 300,
                    'packs' => [['roll', 150, 3950.00, null]], 'stock' => [[450, null, null]]],
                ['name' => 'THHN Wire 3.5mm² (per meter)', 'brand' => 'Phelps Dodge', 'cat' => 'elec', 'uom' => 'm', 'price' => 42.00, 'cost' => 33.00, 'rop' => 100, 'roq' => 300,
                    'packs' => [['roll', 150, 6000.00, null]], 'stock' => [[300, null, null]]],
                ['name' => 'LED Bulb 9W Daylight', 'brand' => 'Firefly', 'cat' => 'elec', 'uom' => 'pc', 'price' => 115.00, 'cost' => 82.00, 'rop' => 12, 'roq' => 48,
                    'barcode' => '4806012345011', 'packs' => [['box', 12, 1300.00, null]], 'stock' => [[60, null, null]]],
                ['name' => 'Universal Outlet 2-gang', 'brand' => 'Royu', 'cat' => 'elec', 'uom' => 'pc', 'price' => 95.00, 'cost' => 68.00, 'rop' => 10, 'roq' => 30, 'stock' => [[40, null, null]]],
                ['name' => 'Circuit Breaker 30A', 'brand' => 'Royu', 'cat' => 'elec', 'uom' => 'pc', 'price' => 320.00, 'cost' => 240.00, 'rop' => 5, 'roq' => 20, 'stock' => [[12, null, null]]],
                ['name' => 'PVC Pipe 1/2" x 3m', 'brand' => 'Neltex', 'cat' => 'plumb', 'uom' => 'pc', 'price' => 135.00, 'cost' => 102.00, 'rop' => 20, 'roq' => 60, 'stock' => [[50, null, null]]],
                ['name' => 'PVC Elbow 1/2"', 'brand' => 'Neltex', 'cat' => 'plumb', 'uom' => 'pc', 'price' => 12.00, 'cost' => 7.50, 'rop' => 50, 'roq' => 200, 'stock' => [[200, null, null]]],
                ['name' => 'Teflon Tape', 'cat' => 'plumb', 'uom' => 'roll', 'price' => 15.00, 'cost' => 8.00, 'rop' => 24, 'roq' => 100, 'stock' => [[100, null, null]]],
                ['name' => 'Faucet Stainless 1/2"', 'cat' => 'plumb', 'uom' => 'pc', 'price' => 185.00, 'cost' => 130.00, 'rop' => 6, 'roq' => 24, 'stock' => [[18, null, null]]],
                ['name' => 'Boysen Latex Flat White', 'brand' => 'Boysen', 'cat' => 'paint', 'uom' => 'gal', 'price' => 720.00, 'cost' => 590.00, 'rop' => 6, 'roq' => 24, 'lots' => 1,
                    'packs' => [['L', 1, 210.00, null]], 'stock' => [[24, 'BY2408', 540]]],
                ['name' => 'Boysen Semi-Gloss Enamel White', 'brand' => 'Boysen', 'cat' => 'paint', 'uom' => 'gal', 'price' => 890.00, 'cost' => 735.00, 'rop' => 4, 'roq' => 12, 'lots' => 1,
                    'stock' => [[12, 'BY2411', 700]]],
                ['name' => 'Paint Thinner 1L', 'cat' => 'paint', 'uom' => 'btl', 'price' => 110.00, 'cost' => 80.00, 'rop' => 6, 'roq' => 24, 'stock' => [[24, null, null]]],
                ['name' => 'Paint Roller 7" with tray', 'cat' => 'paint', 'uom' => 'set', 'price' => 165.00, 'cost' => 110.00, 'rop' => 5, 'roq' => 20, 'stock' => [[15, null, null]]],
                ['name' => 'Claw Hammer 16oz', 'brand' => 'Stanley', 'cat' => 'tools', 'uom' => 'pc', 'price' => 450.00, 'cost' => 320.00, 'rop' => 3, 'roq' => 10, 'stock' => [[8, null, null]]],
                ['name' => 'Steel Tape Measure 5m', 'brand' => 'Stanley', 'cat' => 'tools', 'uom' => 'pc', 'price' => 180.00, 'cost' => 120.00, 'rop' => 5, 'roq' => 20, 'stock' => [[15, null, null]]],
                ['name' => 'Cutting Disc 4" (metal)', 'brand' => 'Bosch', 'cat' => 'tools', 'uom' => 'pc', 'price' => 45.00, 'cost' => 30.00, 'rop' => 20, 'roq' => 100, 'packs' => [['box', 25, 1000.00, null]], 'stock' => [[100, null, null]]],
                ['name' => 'Work Gloves (pair)', 'cat' => 'tools', 'uom' => 'pair', 'price' => 65.00, 'cost' => 40.00, 'rop' => 12, 'roq' => 48, 'stock' => [[36, null, null]]],
                ['name' => 'Delivery (within town)', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 300.00],
                ['name' => 'Pipe Threading Service', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 50.00],
            ],
        ];
    }

    /**
     * Motorcycle helmets, riding gear and parts shop. Helmets are one item per size (each size is its own stock),
     * oils and batteries carry lot numbers, and two weeks of closed business days give the dashboard and reports data.
     */
    private static function motoparts(): array
    {
        $helmets = [];
        // [model, brand, type label, price, cost, sizes => stock]
        foreach ([
            ['Spyder Recon Full-Face Matte Black', 'Spyder', 'full', 3450.00, 2420.00, ['M' => 4, 'L' => 6, 'XL' => 3]],
            ['Gille GTS Full-Face Gloss White', 'Gille', 'full', 2650.00, 1850.00, ['M' => 5, 'L' => 5, 'XL' => 2]],
            ['EVO GT-Pro Full-Face Dual Visor', 'EVO', 'full', 1950.00, 1320.00, ['M' => 6, 'L' => 8, 'XL' => 4]],
            ['LS2 FF353 Rapid Full-Face', 'LS2', 'full', 4650.00, 3350.00, ['M' => 3, 'L' => 4, 'XL' => 2]],
            ['KYT NF-R Full-Face Track', 'KYT', 'full', 6800.00, 4950.00, ['M' => 2, 'L' => 3]],
            ['HJC i10 Full-Face Solid Black', 'HJC', 'full', 8900.00, 6600.00, ['L' => 2, 'XL' => 1]],
            ['AGV K1 S Full-Face', 'AGV', 'full', 16500.00, 12600.00, ['L' => 1]],
            ['LS2 FF902 Scope Modular', 'LS2', 'modular', 7650.00, 5600.00, ['M' => 2, 'L' => 3, 'XL' => 2]],
            ['Gille 168 Modular Dual Visor', 'Gille', 'modular', 3250.00, 2280.00, ['M' => 3, 'L' => 4, 'XL' => 2]],
            ['EVO VXR-4 Modular', 'EVO', 'modular', 2650.00, 1800.00, ['L' => 5, 'XL' => 3]],
            ['HJC i90 Modular', 'HJC', 'modular', 11800.00, 8700.00, ['L' => 1, 'XL' => 1]],
            ['EVO RX-7 Open-Face', 'EVO', 'open', 1250.00, 820.00, ['M' => 8, 'L' => 10]],
            ['Gille 135 Open-Face Retro', 'Gille', 'open', 1550.00, 1050.00, ['M' => 4, 'L' => 5]],
            ['LS2 OF600 Copter Open-Face', 'LS2', 'open', 3850.00, 2750.00, ['M' => 2, 'L' => 3]],
            ['Spyder Wing Half-Face', 'Spyder', 'open', 1150.00, 760.00, ['M' => 6, 'L' => 6]],
        ] as [$model, $brand, $cat, $price, $cost, $sizes]) {
            foreach ($sizes as $size => $qty) {
                $helmets[] = ['name' => "$model - $size", 'brand' => $brand, 'cat' => $cat, 'uom' => 'pc', 'price' => $price, 'cost' => $cost,
                    'rop' => 1, 'roq' => 3, 'stock' => [[$qty, null, null]]];
            }
        }
        $items = array_merge($helmets, [
            // Riding gear & accessories
            ['name' => 'Riding Gloves Full-Finger Mesh', 'brand' => 'Probiker', 'cat' => 'gear', 'uom' => 'pair', 'price' => 450.00, 'cost' => 260.00, 'rop' => 6, 'roq' => 24, 'barcode' => '4809990010017', 'stock' => [[24, null, null]]],
            ['name' => 'Komine GK-162 Protect Mesh Gloves', 'brand' => 'Komine', 'cat' => 'gear', 'uom' => 'pair', 'price' => 2450.00, 'cost' => 1750.00, 'rop' => 2, 'roq' => 6, 'stock' => [[6, null, null]]],
            ['name' => 'Mesh Riding Jacket CE Armor', 'cat' => 'gear', 'uom' => 'pc', 'price' => 2850.00, 'cost' => 1950.00, 'rop' => 2, 'roq' => 6, 'stock' => [[8, null, null]]],
            ['name' => 'Rain Suit Jacket + Pants', 'cat' => 'gear', 'uom' => 'set', 'price' => 650.00, 'cost' => 380.00, 'rop' => 6, 'roq' => 24, 'barcode' => '4809990010024', 'stock' => [[30, null, null]]],
            ['name' => 'Knee & Shin Guard', 'cat' => 'gear', 'uom' => 'pair', 'price' => 550.00, 'cost' => 330.00, 'rop' => 4, 'roq' => 12, 'stock' => [[12, null, null]]],
            ['name' => 'Balaclava Face Mask', 'cat' => 'gear', 'uom' => 'pc', 'price' => 120.00, 'cost' => 55.00, 'rop' => 20, 'roq' => 60, 'barcode' => '4809990010031', 'stock' => [[60, null, null]]],
            ['name' => 'Helmet Visor Smoke (universal)', 'cat' => 'gear', 'uom' => 'pc', 'price' => 650.00, 'cost' => 380.00, 'rop' => 4, 'roq' => 12, 'stock' => [[10, null, null]]],
            ['name' => 'Bluetooth Helmet Intercom', 'brand' => 'FreedConn', 'cat' => 'gear', 'uom' => 'pc', 'price' => 2850.00, 'cost' => 1950.00, 'rop' => 2, 'roq' => 6, 'stock' => [[5, null, null]]],
            ['name' => 'Phone Holder Handlebar Mount', 'cat' => 'gear', 'uom' => 'pc', 'price' => 450.00, 'cost' => 230.00, 'rop' => 5, 'roq' => 20, 'stock' => [[18, null, null]]],
            ['name' => 'Disc Brake Lock with Alarm', 'cat' => 'gear', 'uom' => 'pc', 'price' => 750.00, 'cost' => 450.00, 'rop' => 3, 'roq' => 10, 'stock' => [[9, null, null]]],

            // Oils & fluids (lot numbers)
            ['name' => 'Motul 3100 Gold 4T 10W-40 1L', 'brand' => 'Motul', 'cat' => 'oil', 'uom' => 'btl', 'price' => 420.00, 'cost' => 325.00, 'rop' => 12, 'roq' => 48, 'lots' => 1,
                'wprice' => 395.00, 'wmin' => 12, 'barcode' => '4809990020016', 'packs' => [['case', 12, 4740.00, null]], 'stock' => [[48, 'MT2508', 1460]]],
            ['name' => 'Shell Advance AX7 10W-40 1L', 'brand' => 'Shell', 'cat' => 'oil', 'uom' => 'btl', 'price' => 335.00, 'cost' => 255.00, 'rop' => 12, 'roq' => 48, 'lots' => 1,
                'barcode' => '4809990020023', 'packs' => [['case', 12, 3780.00, null]], 'stock' => [[36, 'SH2509', 1500]]],
            ['name' => 'Petron Sprint 4T 20W-40 0.8L', 'brand' => 'Petron', 'cat' => 'oil', 'uom' => 'btl', 'price' => 195.00, 'cost' => 148.00, 'rop' => 24, 'roq' => 96, 'lots' => 1,
                'wprice' => 182.00, 'wmin' => 24, 'barcode' => '4809990020030', 'packs' => [['case', 24, 4380.00, null]], 'stock' => [[96, 'PS2510', 1400]]],
            ['name' => 'Yamalube Scooter Oil 0.8L', 'brand' => 'Yamaha', 'cat' => 'oil', 'uom' => 'btl', 'price' => 255.00, 'cost' => 195.00, 'rop' => 12, 'roq' => 48, 'lots' => 1,
                'barcode' => '4809990020047', 'stock' => [[48, 'YL2507', 1300]]],
            ['name' => 'Castrol Power1 Scooter 10W-40 0.8L', 'brand' => 'Castrol', 'cat' => 'oil', 'uom' => 'btl', 'price' => 290.00, 'cost' => 220.00, 'rop' => 12, 'roq' => 48, 'lots' => 1,
                'stock' => [[36, 'CP2509', 1420]]],
            ['name' => 'Scooter Gear Oil 120ml', 'brand' => 'Motul', 'cat' => 'oil', 'uom' => 'btl', 'price' => 95.00, 'cost' => 62.00, 'rop' => 24, 'roq' => 96, 'lots' => 1, 'stock' => [[72, 'GO2506', 1100]]],
            ['name' => 'Brake Fluid DOT 4 250ml', 'brand' => 'Prestone', 'cat' => 'oil', 'uom' => 'btl', 'price' => 185.00, 'cost' => 120.00, 'rop' => 6, 'roq' => 24, 'lots' => 1, 'stock' => [[24, 'BF2505', 900]]],
            ['name' => 'Chain Lube Spray 400ml', 'brand' => 'Motul', 'cat' => 'oil', 'uom' => 'can', 'price' => 480.00, 'cost' => 340.00, 'rop' => 4, 'roq' => 12, 'stock' => [[15, null, null]]],
            ['name' => 'Radiator Coolant 1L', 'brand' => 'Yamalube', 'cat' => 'oil', 'uom' => 'btl', 'price' => 220.00, 'cost' => 150.00, 'rop' => 6, 'roq' => 24, 'stock' => [[20, null, null]]],

            // Brakes
            ['name' => 'Brake Pad Front - Honda Click 125/150', 'brand' => 'Elig', 'cat' => 'brake', 'uom' => 'set', 'price' => 320.00, 'cost' => 195.00, 'rop' => 6, 'roq' => 24, 'barcode' => '4809990030015', 'stock' => [[20, null, null]]],
            ['name' => 'Brake Pad Front - Yamaha NMAX/Aerox', 'brand' => 'Bendix', 'cat' => 'brake', 'uom' => 'set', 'price' => 480.00, 'cost' => 310.00, 'rop' => 6, 'roq' => 24, 'stock' => [[18, null, null]]],
            ['name' => 'Brake Pad Front - Yamaha Mio i125', 'brand' => 'Elig', 'cat' => 'brake', 'uom' => 'set', 'price' => 280.00, 'cost' => 170.00, 'rop' => 6, 'roq' => 24, 'stock' => [[22, null, null]]],
            ['name' => 'Brake Pad Front - Suzuki Raider 150', 'brand' => 'Brembo', 'cat' => 'brake', 'uom' => 'set', 'price' => 1150.00, 'cost' => 820.00, 'rop' => 2, 'roq' => 8, 'stock' => [[6, null, null]]],
            ['name' => 'Brake Shoe Rear - Honda Wave/XRM', 'brand' => 'Elig', 'cat' => 'brake', 'uom' => 'set', 'price' => 220.00, 'cost' => 130.00, 'rop' => 6, 'roq' => 24, 'stock' => [[25, null, null]]],

            // Drive train
            ['name' => 'DID 428 Chain 120L Gold', 'brand' => 'DID', 'cat' => 'drive', 'uom' => 'pc', 'price' => 950.00, 'cost' => 680.00, 'rop' => 3, 'roq' => 12, 'stock' => [[10, null, null]]],
            ['name' => 'RK 428 Chain 120L Standard', 'brand' => 'RK', 'cat' => 'drive', 'uom' => 'pc', 'price' => 820.00, 'cost' => 580.00, 'rop' => 3, 'roq' => 12, 'stock' => [[12, null, null]]],
            ['name' => 'Chain & Sprocket Set - Honda XRM 125', 'brand' => 'Osaka', 'cat' => 'drive', 'uom' => 'set', 'price' => 680.00, 'cost' => 450.00, 'rop' => 3, 'roq' => 10, 'stock' => [[10, null, null]]],
            ['name' => 'Rear Sprocket 428-41T', 'brand' => 'Sun', 'cat' => 'drive', 'uom' => 'pc', 'price' => 420.00, 'cost' => 280.00, 'rop' => 3, 'roq' => 10, 'stock' => [[8, null, null]]],
            ['name' => 'Front Sprocket 428-14T', 'brand' => 'JT', 'cat' => 'drive', 'uom' => 'pc', 'price' => 280.00, 'cost' => 170.00, 'rop' => 3, 'roq' => 10, 'stock' => [[10, null, null]]],
            ['name' => 'CVT Drive Belt - Honda Click 125', 'brand' => 'Bando', 'cat' => 'drive', 'uom' => 'pc', 'price' => 880.00, 'cost' => 620.00, 'rop' => 3, 'roq' => 10, 'stock' => [[8, null, null]]],
            ['name' => 'CVT Drive Belt - Yamaha NMAX 155', 'brand' => 'Bando', 'cat' => 'drive', 'uom' => 'pc', 'price' => 1350.00, 'cost' => 960.00, 'rop' => 3, 'roq' => 10, 'stock' => [[6, null, null]]],
            ['name' => 'Flyball Roller Set 13g', 'cat' => 'drive', 'uom' => 'set', 'price' => 350.00, 'cost' => 200.00, 'rop' => 3, 'roq' => 10, 'stock' => [[10, null, null]]],

            // Engine & electrical
            ['name' => 'NGK Spark Plug CPR8EA-9', 'brand' => 'NGK', 'cat' => 'engine', 'uom' => 'pc', 'price' => 180.00, 'cost' => 115.00, 'rop' => 10, 'roq' => 40, 'barcode' => '4809990040014',
                'packs' => [['box', 10, 1650.00, null]], 'stock' => [[40, null, null]]],
            ['name' => 'NGK Iridium Spark Plug CR8EIX', 'brand' => 'NGK', 'cat' => 'engine', 'uom' => 'pc', 'price' => 650.00, 'cost' => 450.00, 'rop' => 4, 'roq' => 12, 'stock' => [[12, null, null]]],
            ['name' => 'Air Filter - Yamaha NMAX 155', 'brand' => 'Hiflo', 'cat' => 'engine', 'uom' => 'pc', 'price' => 380.00, 'cost' => 240.00, 'rop' => 4, 'roq' => 12, 'stock' => [[12, null, null]]],
            ['name' => 'Air Filter - Honda Click 125/150', 'brand' => 'Hiflo', 'cat' => 'engine', 'uom' => 'pc', 'price' => 320.00, 'cost' => 200.00, 'rop' => 4, 'roq' => 12, 'stock' => [[14, null, null]]],
            ['name' => 'Oil Filter - Suzuki Raider/Smash', 'brand' => 'Hiflo', 'cat' => 'engine', 'uom' => 'pc', 'price' => 150.00, 'cost' => 85.00, 'rop' => 6, 'roq' => 24, 'stock' => [[20, null, null]]],
            ['name' => 'Motolite MF 5L Battery 12V', 'brand' => 'Motolite', 'cat' => 'engine', 'uom' => 'pc', 'price' => 1250.00, 'cost' => 920.00, 'rop' => 3, 'roq' => 10, 'lots' => 1, 'stock' => [[8, 'ML2509', null]]],
            ['name' => 'Yuasa YTZ5S Battery 12V', 'brand' => 'Yuasa', 'cat' => 'engine', 'uom' => 'pc', 'price' => 1650.00, 'cost' => 1220.00, 'rop' => 2, 'roq' => 8, 'lots' => 1, 'stock' => [[6, 'YU2508', null]]],
            ['name' => 'Outdo YTX7A-BS Battery 12V', 'brand' => 'Outdo', 'cat' => 'engine', 'uom' => 'pc', 'price' => 1450.00, 'cost' => 1050.00, 'rop' => 2, 'roq' => 8, 'lots' => 1, 'stock' => [[5, 'OD2510', null]]],
            ['name' => 'LED Headlight Bulb H4', 'cat' => 'engine', 'uom' => 'pc', 'price' => 650.00, 'cost' => 380.00, 'rop' => 4, 'roq' => 12, 'stock' => [[12, null, null]]],

            // Tires & tubes
            ['name' => 'IRC Tubeless Tire 80/90-14', 'brand' => 'IRC', 'cat' => 'tire', 'uom' => 'pc', 'price' => 1250.00, 'cost' => 900.00, 'rop' => 3, 'roq' => 10, 'stock' => [[10, null, null]]],
            ['name' => 'IRC Tubeless Tire 90/90-14', 'brand' => 'IRC', 'cat' => 'tire', 'uom' => 'pc', 'price' => 1450.00, 'cost' => 1050.00, 'rop' => 3, 'roq' => 10, 'stock' => [[8, null, null]]],
            ['name' => 'Maxxis Victra Tire 110/70-13', 'brand' => 'Maxxis', 'cat' => 'tire', 'uom' => 'pc', 'price' => 1850.00, 'cost' => 1350.00, 'rop' => 2, 'roq' => 8, 'stock' => [[6, null, null]]],
            ['name' => 'Pirelli Diablo Rosso Scooter 130/70-13', 'brand' => 'Pirelli', 'cat' => 'tire', 'uom' => 'pc', 'price' => 3450.00, 'cost' => 2600.00, 'rop' => 2, 'roq' => 6, 'stock' => [[4, null, null]]],
            ['name' => 'Michelin City Grip 2 120/70-12', 'brand' => 'Michelin', 'cat' => 'tire', 'uom' => 'pc', 'price' => 3250.00, 'cost' => 2450.00, 'rop' => 2, 'roq' => 6, 'stock' => [[4, null, null]]],
            ['name' => 'Corsa Platinum Tire 70/90-17', 'brand' => 'Corsa', 'cat' => 'tire', 'uom' => 'pc', 'price' => 980.00, 'cost' => 690.00, 'rop' => 3, 'roq' => 12, 'stock' => [[12, null, null]]],
            ['name' => 'Inner Tube 2.75-17', 'brand' => 'IRC', 'cat' => 'tire', 'uom' => 'pc', 'price' => 220.00, 'cost' => 140.00, 'rop' => 6, 'roq' => 24, 'stock' => [[24, null, null]]],
            ['name' => 'Tire Sealant 350ml', 'cat' => 'tire', 'uom' => 'btl', 'price' => 280.00, 'cost' => 160.00, 'rop' => 4, 'roq' => 12, 'stock' => [[12, null, null]]],

            // Shop services
            ['name' => 'Oil Change Labor', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 100.00],
            ['name' => 'Tire Mounting & Balancing', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 150.00],
            ['name' => 'CVT Cleaning', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 350.00],
            ['name' => 'Brake Pad Installation', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 120.00],
            ['name' => 'Chain Adjust & Lube', 'cat' => 'svc', 'uom' => 'pc', 'type' => 'service', 'price' => 100.00],
        ]);
        return [
            'sku_prefix' => 'MC', 'opening_days' => 21, 'history' => ['days' => 14],
            'settings' => ['business_name' => 'MotoGear Helmets & Parts', 'business_type' => 'general', 'receipt_title' => 'SALES INVOICE',
                'business_address' => 'Banawe St., Quezon City', 'receipt_footer' => 'Ride safe! Helmets are non-returnable once worn.', 'auto_backup' => '0'],
            'categories' => [['full', 'Full-Face Helmets', '#b91c1c'], ['modular', 'Modular Helmets', '#7c3aed'], ['open', 'Open-Face Helmets', '#db2777'],
                ['gear', 'Riding Gear & Accessories', '#0f766e'], ['oil', 'Oils & Fluids', '#a16207'], ['brake', 'Brakes', '#374151'],
                ['drive', 'Chain, Sprocket & CVT', '#1d4ed8'], ['engine', 'Engine & Electrical', '#b45309'], ['tire', 'Tires & Tubes', '#111827'], ['svc', 'Shop Services', '#15803d']],
            'suppliers' => [['Metro Helmet Distributors Inc.', 30], ['Banawe Moto Parts Trading', 15], ['QC Tire & Battery Supply', 15], ['Lubricants Wholesale Center', 7]],
            'customers' => [['JM Motor Repair Shop (charge account)', 15, 30000], ['Riders Delivery Cooperative', 30, 50000]],
            'employees' => [['Mark Reyes', 'Store Supervisor'], ['Paolo Garcia', 'Sales Clerk'], ['Jun Villanueva', 'Mechanic']],
            'items' => $items,
        ];
    }

    /**
     * Closed business days with walk-in sales, so the dashboard, X/Z readings and sales reports have something to show.
     * Deterministic (fixed random seed); each day is opened, sold through the normal POS services and closed with no variance.
     */
    private static function salesHistory(array $cfg): void
    {
        mt_srand(6);
        $days = (int) ($cfg['days'] ?? 14);
        $chargeTo = (int) DB::value('SELECT id FROM customers ORDER BY id LIMIT 1');
        $names = ['', '', '', 'Kuya Rommel', 'Ate Joy', 'Sir Dennis', 'Carlo M.', 'Grab rider', 'Angelo', 'Ma\'am Liza'];
        for ($d = $days; $d >= 1; $d--) {
            $date = add_days(today(), -$d);
            $session = \App\Services\Pos\CashSessions::open(3000, $date);
            $count = mt_rand(5, 11);
            for ($n = 0; $n < $count; $n++) {
                $tid = (int) \App\Services\Pos\Tickets::create(['customer_name' => $names[mt_rand(0, count($names) - 1)]])['id'];
                $basket = mt_rand(1, 100) <= 30
                    ? DB::all("SELECT id FROM items WHERE category_id IN (SELECT id FROM categories WHERE name LIKE '%Helmets') AND stock_qty >= 1 ORDER BY random() LIMIT 1")
                    : DB::all("SELECT id FROM items WHERE active = 1 AND (item_type = 'service' OR stock_qty >= 3) ORDER BY random() LIMIT " . mt_rand(1, 3));
                foreach ($basket as $row) \App\Services\Pos\Tickets::addItem($tid, (int) $row['id'], 1);
                $total = (float) \App\Services\Pos\Tickets::recalc($tid)['total'];
                $roll = mt_rand(1, 100);
                if ($roll <= 55) $pay = [['method' => 'cash', 'amount' => ceil($total / 100) * 100]];
                elseif ($roll <= 82) $pay = [['method' => 'gcash', 'amount' => $total, 'reference' => (string) mt_rand(1000000000, 9999999999)]];
                elseif ($roll <= 95) $pay = [['method' => 'card', 'amount' => $total, 'reference' => (string) mt_rand(100000, 999999)]];
                else $pay = [['method' => 'charge', 'amount' => $total, 'customer_id' => $chargeTo]];
                \App\Services\Pos\Tickets::pay($tid, $pay);
            }
            $report = \App\Services\Pos\CashSessions::report((int) $session['id']);
            \App\Services\Pos\CashSessions::close([], (float) $report['cash']['expected']);
        }
        // Spread the timestamps over each business day (the services stamp everything with the install time)
        DB::run("UPDATE cash_sessions SET opened_at = business_date + time '08:30', closed_at = business_date + time '19:15'");
        DB::run("UPDATE tickets SET created_at = business_date + time '09:00' + (id % 37) * interval '15 minutes',
                 paid_at = business_date + time '09:03' + (id % 37) * interval '15 minutes'");
        DB::run('UPDATE payments p SET created_at = t.paid_at FROM tickets t WHERE t.id = p.ticket_id');
    }
}
