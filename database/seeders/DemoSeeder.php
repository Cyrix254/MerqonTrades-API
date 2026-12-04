<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('merqon.demo_password');

        if (!$password || strlen($password) < 8) {
            $this->command->error('Set DEMO_PASSWORD (at least 8 characters) in your environment first.');

            return;
        }

        $owner = User::updateOrCreate(
            ['email' => 'demo.owner@merqontrades.test'],
            ['name' => 'Demo Owner', 'password' => $password, 'role' => 'admin', 'is_active' => true]
        );

        $attendant = User::updateOrCreate(
            ['email' => 'demo.attendant@merqontrades.test'],
            ['name' => 'Demo Attendant', 'password' => $password, 'role' => 'attendant', 'is_active' => true]
        );

        // sku => [name, category, cost, price, opening quantity, low-stock alert]
        $catalogue = [
            'BEV-COLA' => ['Soda 500ml', 'Beverages', 40, 60, 60, 10],
            'BEV-WATER' => ['Mineral Water 1L', 'Beverages', 30, 50, 50, 10],
            'BEV-JUICE' => ['Fruit Juice 1L', 'Beverages', 110, 150, 25, 6],
            'GRO-SUGAR' => ['Sugar 1kg', 'Groceries', 150, 180, 26, 8],
            'GRO-RICE' => ['Rice 2kg', 'Groceries', 260, 320, 20, 5],
            'GRO-OIL' => ['Cooking Oil 1L', 'Groceries', 280, 340, 18, 5],
            'GRO-BREAD' => ['Bread 400g', 'Groceries', 55, 70, 25, 6],
            'HOU-SOAP' => ['Bar Soap', 'Household', 70, 100, 40, 8],
            'HOU-DETER' => ['Detergent 1kg', 'Household', 190, 240, 12, 4],
            'HOU-TISSUE' => ['Tissue Paper 4-pack', 'Household', 120, 160, 15, 4],
        ];

        $products = [];

        foreach ($catalogue as $sku => [$name, $categoryName, $cost, $price, $quantity, $threshold]) {
            $category = Category::firstOrCreate(['name' => $categoryName]);

            $product = Product::firstOrCreate(
                ['sku' => $sku],
                [
                    'category_id' => $category->id,
                    'name' => $name,
                    'cost_price' => $cost,
                    'selling_price' => $price,
                    'quantity' => $quantity,
                    'low_stock_threshold' => $threshold,
                ]
            );

            if ($product->wasRecentlyCreated) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $owner->id,
                    'type' => 'stock_in',
                    'quantity_change' => $quantity,
                    'reason' => 'Opening stock',
                ]);
            }

            $products[$sku] = $product;
        }

        if (Sale::exists()) {
            $this->command->info('Sales already exist, so no sample sales were added.');

            return;
        }

        // [days ago, hour, who served, [[sku, quantity], ...]]
        $plan = [
            [6, 9, 'a', [['BEV-COLA', 6], ['GRO-BREAD', 3], ['GRO-SUGAR', 2]]],
            [6, 15, 'o', [['BEV-WATER', 4], ['GRO-RICE', 2]]],
            [5, 10, 'a', [['GRO-SUGAR', 3], ['GRO-OIL', 1], ['BEV-COLA', 4]]],
            [5, 17, 'a', [['HOU-DETER', 1], ['HOU-SOAP', 2]]],
            [4, 9, 'a', [['GRO-RICE', 3], ['GRO-BREAD', 4]]],
            [4, 13, 'o', [['BEV-JUICE', 2], ['GRO-SUGAR', 4], ['HOU-TISSUE', 1]]],
            [3, 11, 'a', [['BEV-COLA', 8], ['BEV-WATER', 6]]],
            [3, 16, 'a', [['GRO-RICE', 3], ['GRO-OIL', 2], ['HOU-SOAP', 3], ['HOU-DETER', 2]]],
            [2, 9, 'a', [['GRO-SUGAR', 5], ['GRO-BREAD', 5]]],
            [2, 14, 'a', [['BEV-JUICE', 3], ['HOU-TISSUE', 2], ['GRO-RICE', 2]]],
            [1, 10, 'a', [['BEV-COLA', 5], ['GRO-SUGAR', 4], ['HOU-DETER', 3]]],
            [1, 18, 'o', [['GRO-OIL', 2], ['HOU-SOAP', 2], ['GRO-RICE', 3]]],
            [0, 9, 'a', [['GRO-SUGAR', 3], ['BEV-WATER', 5], ['HOU-DETER', 3]]],
            [0, 11, 'a', [['GRO-RICE', 3], ['GRO-BREAD', 3], ['BEV-COLA', 4]]],
        ];

        foreach ($plan as [$daysAgo, $hour, $who, $lines]) {
            $when = now()->subDays($daysAgo)->setTime($hour, 0);
            if ($when->isFuture()) {
                $when = now();
            }

            $server = $who === 'o' ? $owner : $attendant;

            // Keep only the lines that the remaining stock can cover
            $valid = [];
            $total = 0;
            $profit = 0;

            foreach ($lines as [$sku, $qty]) {
                $product = $products[$sku]->fresh();

                if ($product->quantity < $qty) {
                    continue;
                }

                $valid[] = [$product, $qty];
                $total += $product->selling_price * $qty;
                $profit += ($product->selling_price - $product->cost_price) * $qty;
            }

            if (!$valid) {
                continue;
            }

            $sale = (new Sale)->forceFill([
                'user_id' => $server->id,
                'total_amount' => round($total, 2),
                'total_profit' => round($profit, 2),
                'created_at' => $when,
                'updated_at' => $when,
            ]);
            $sale->save();

            foreach ($valid as [$product, $qty]) {
                (new SaleItem)->forceFill([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'selling_price' => $product->selling_price,
                    'cost_price' => $product->cost_price,
                    'created_at' => $when,
                    'updated_at' => $when,
                ])->save();

                $product->decrement('quantity', $qty);

                (new StockMovement)->forceFill([
                    'product_id' => $product->id,
                    'user_id' => $server->id,
                    'type' => 'sale',
                    'quantity_change' => -$qty,
                    'reason' => 'Sale #' . $sale->id,
                    'created_at' => $when,
                    'updated_at' => $when,
                ])->save();
            }
        }

        $this->command->info('Demo accounts and sample data are ready.');
    }
}