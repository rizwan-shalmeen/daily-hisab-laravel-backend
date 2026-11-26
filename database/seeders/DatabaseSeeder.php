<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\IncomeCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Create Default Admin User
        $admin = User::firstOrCreate(
            ['email' => 'admin@dailyhisab.pk'],
            [
                'name' => 'System Administrator',
                'phone_number' => '+923001234567',
                'password' => Hash::make('Admin1234!#'),
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 2. Create Default Test Customer / User
        $demoUser = User::firstOrCreate(
            ['email' => 'demo@dailyhisab.pk'],
            [
                'name' => 'Tariq Mehmood',
                'phone_number' => '+923129876543',
                'password' => Hash::make('Password123!#'),
                'role' => 'user',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 3. Default Expense Categories (12 mandated categories)
        $expenseCategories = [
            ['name' => 'Food', 'name_ur' => 'کھانا پینا', 'icon' => 'restaurant', 'color' => '#FF5722'],
            ['name' => 'Groceries', 'name_ur' => 'سودا سلف / راشن', 'icon' => 'shopping-cart', 'color' => '#4CAF50'],
            ['name' => 'Transport', 'name_ur' => 'ٹرانسپورٹ / سفر', 'icon' => 'car', 'color' => '#2196F3'],
            ['name' => 'Rent', 'name_ur' => 'کرایہ', 'icon' => 'home', 'color' => '#9C27B0'],
            ['name' => 'Electricity', 'name_ur' => 'بجلی کا بل', 'icon' => 'bolt', 'color' => '#FFC107'],
            ['name' => 'Gas', 'name_ur' => 'سوئی گیس کا بل', 'icon' => 'flame', 'color' => '#FF9800'],
            ['name' => 'Water', 'name_ur' => 'پانی کا بل', 'icon' => 'water', 'color' => '#00BCD4'],
            ['name' => 'Medical', 'name_ur' => 'علاج و ادویات', 'icon' => 'medkit', 'color' => '#E91E63'],
            ['name' => 'Education', 'name_ur' => 'تعلیم و فیس', 'icon' => 'school', 'color' => '#3F51B5'],
            ['name' => 'Shopping', 'name_ur' => 'خریداری / کپڑے', 'icon' => 'pricetag', 'color' => '#E040FB'],
            ['name' => 'Mobile and Internet', 'name_ur' => 'موبائل اور انٹرنیٹ', 'icon' => 'phone-portrait', 'color' => '#009688'],
            ['name' => 'Other', 'name_ur' => 'دیگر اخراجات', 'icon' => 'ellipsis-horizontal', 'color' => '#607D8B'],
        ];

        foreach ($expenseCategories as $cat) {
            ExpenseCategory::firstOrCreate(
                ['name' => $cat['name'], 'user_id' => null],
                [
                    'id' => (string) Str::uuid(),
                    'name_ur' => $cat['name_ur'],
                    'icon' => $cat['icon'],
                    'color' => $cat['color'],
                    'is_default' => true,
                    'version' => 1,
                ]
            );
        }

        // 4. Default Income Categories
        $incomeCategories = [
            ['name' => 'Salary', 'name_ur' => 'تنخواہ', 'icon' => 'cash', 'color' => '#2E7D32'],
            ['name' => 'Business', 'name_ur' => 'کاروبار / منافع', 'icon' => 'briefcase', 'color' => '#1565C0'],
            ['name' => 'Daily Wages', 'name_ur' => 'دیہاڑی', 'icon' => 'hammer', 'color' => '#E65100'],
            ['name' => 'Rental Income', 'name_ur' => 'جائیداد کا کرایہ', 'icon' => 'business', 'color' => '#6A1B9A'],
            ['name' => 'Freelance / Projects', 'name_ur' => 'فری لانس / پراجیکٹ', 'icon' => 'laptop', 'color' => '#00838F'],
            ['name' => 'Other Income', 'name_ur' => 'دیگر آمدن', 'icon' => 'wallet', 'color' => '#455A64'],
        ];

        foreach ($incomeCategories as $cat) {
            IncomeCategory::firstOrCreate(
                ['name' => $cat['name'], 'user_id' => null],
                [
                    'id' => (string) Str::uuid(),
                    'name_ur' => $cat['name_ur'],
                    'icon' => $cat['icon'],
                    'color' => $cat['color'],
                    'is_default' => true,
                    'version' => 1,
                ]
            );
        }
    }
}
