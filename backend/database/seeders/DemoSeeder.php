<?php

namespace Database\Seeders;

use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Actions\RecordTransaction;
use App\Modules\Expense\Actions\RecordExpense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Financing\Actions\RecordBusinessDebt;
use App\Modules\Financing\Actions\RecordDebtPayment;
use App\Modules\Fleet\Actions\AssignDriver;
use App\Modules\Fleet\Actions\ChangeVehicleStatus;
use App\Modules\Fleet\Actions\SaveDriver;
use App\Modules\Fleet\Enums\FuelType;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Actions\RecordInsurance;
use App\Modules\Maintenance\Actions\RecordMaintenance;
use App\Modules\Payroll\Actions\CloseMonth;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Revenue\Actions\RecordRevenue;
use App\Modules\Revenue\Enums\RevenueStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Données de DÉMONSTRATION (fictives) : 4 taxis, 4 chauffeurs, deux mois d'activité.
 * Le mois précédent est clôturé et payé ; le mois en cours est ouvert.
 *
 *   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 *
 * Comptes (mot de passe « Demo1234! ») : demo.proprietaire@taxi-manager.test,
 * demo.gestionnaire@taxi-manager.test, demo.lecteur1@ et demo.lecteur2@taxi-manager.test (lecture seule),
 * et les chauffeurs par téléphone (+242 06 600 00 01 à 04).
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo1234!';

    public function run(): void
    {
        // Données de base indispensables (paramètres, catégories de dépenses), si absentes.
        $this->call(DatabaseSeeder::class);
        mt_srand(2026);
        $today = CarbonImmutable::today();
        $current = Period::current();
        $previous = $current->previous();

        $owner = User::firstOrCreate(['email' => 'demo.proprietaire@taxi-manager.test'], [
            'name' => 'Propriétaire (démo)', 'password' => self::PASSWORD, 'role' => Role::Admin, 'phone' => '+242066000000',
        ]);
        $manager = User::firstOrCreate(['email' => 'demo.gestionnaire@taxi-manager.test'], [
            'name' => 'Gestionnaire (démo)', 'password' => self::PASSWORD, 'role' => Role::Manager,
        ]);
        foreach ([1, 2] as $n) {
            User::firstOrCreate(['email' => "demo.lecteur{$n}@taxi-manager.test"], [
                'name' => "Lecteur {$n} (démo)", 'password' => self::PASSWORD, 'role' => Role::Viewer,
            ]);
        }
        Auth::setUser($owner);

        $fleet = [
            ['TX-402-AA', 'Toyota', 'Corolla', FuelType::Hybrid, 142_000, 'Jean', 'Mabiala', 48_000],
            ['TX-718-BC', 'Hyundai', 'Elantra', FuelType::Petrol, 98_500, 'Patrick', 'Nkounkou', 44_000],
            ['TX-195-DE', 'Kia', 'Rio', FuelType::Petrol, 121_300, 'Arsène', 'Moukala', 40_000],
            ['TX-884-FG', 'Peugeot', '301', FuelType::Diesel, 176_800, 'Christian', 'Ngoma', 36_000],
        ];

        $start = $previous->start;
        $drivers = [];
        foreach ($fleet as $i => [$plate, $brand, $model, $fuel, $km, $first, $last, $avg]) {
            $vehicle = Vehicle::firstOrCreate(['plate_number' => $plate], [
                'brand' => $brand, 'model' => $model, 'color' => 'Vert et blanc', 'year' => 2018 + $i, 'fuel_type' => $fuel,
                'mileage' => $km, 'acquired_on' => $start->subYears(2 + $i)->toDateString(), 'purchase_price' => 6_500_000 + $i * 400_000,
                'status' => VehicleStatus::Active, 'notes' => 'DÉMO — données fictives',
            ]);
            $driver = app(SaveDriver::class)([
                'first_name' => $first, 'last_name' => $last, 'phone' => sprintf('+2420660000%02d', $i + 1),
                'address' => 'Brazzaville (démo)', 'license_number' => 'DEMO-'.(1000 + $i),
                'license_expires_on' => $i === 3 ? $today->addDays(20)->toDateString() : $today->addYears(2)->toDateString(),
                'hired_on' => $start->subYear()->toDateString(), 'payment_method' => $i % 2 ? PaymentMethod::AirtelMoney->value : PaymentMethod::MtnMomo->value,
                'payment_account' => sprintf('06 600 00 %02d', $i + 1), 'password' => self::PASSWORD,
            ]);
            app(AssignDriver::class)($vehicle, $driver, $start->toDateString(), $owner);
            $drivers[] = [$vehicle, $driver, $avg];
        }

        // Recettes quotidiennes : un jour de repos par semaine, quelques remises partielles.
        $categories = ExpenseCategory::pluck('id', 'name');
        foreach (CarbonPeriod::create($start, $today->subDay()) as $day) {
            foreach ($drivers as $i => [$vehicle, $driver, $avg]) {
                if ($day->dayOfWeekIso === 7 - $i % 2 || ($i === 3 && $day->gte($today->subDays(6)))) {
                    continue;
                }
                $amount = (int) round(($avg + mt_rand(-8, 10) * 1000) / 500) * 500;
                $remitted = mt_rand(1, 14) === 1 ? $amount - 5000 * mt_rand(1, 2) : $amount;
                $km = $vehicle->refresh()->mileage;
                app(RecordRevenue::class)([
                    'date' => $day->toDateString(), 'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'amount' => $amount,
                    'remitted_amount' => $remitted, 'start_mileage' => $km, 'end_mileage' => $km + mt_rand(150, 230),
                ], $manager);
                if ($day->dayOfWeekIso === 1) {
                    app(RecordExpense::class)(['date' => $day->toDateString(), 'vehicle_id' => $vehicle->id,
                        'expense_category_id' => $categories[$vehicle->fuel_type === FuelType::Diesel ? 'Gasoil' : 'Essence'],
                        'liters' => 35 + mt_rand(0, 10), 'unit_price' => $vehicle->fuel_type === FuelType::Diesel ? 650 : 695, 'supplier' => 'Station (démo)'], $owner);
                    app(RecordExpense::class)(['date' => $day->toDateString(), 'vehicle_id' => $vehicle->id,
                        'expense_category_id' => $categories['Lavage'], 'amount' => 2_000], $manager);
                }
            }
        }

        // Charges administratives et frais généraux.
        foreach ([$previous, $current] as $period) {
            app(RecordExpense::class)(['date' => $period->start->addDays(2)->toDateString(), 'expense_category_id' => $categories['Communication'],
                'label' => 'Forfaits téléphoniques', 'amount' => 15_000], $owner);
        }
        // Assurances : une échéance à J-12, une à J-5, une valide, une expirée.
        foreach ([12, 5, 200, -3] as $i => $daysLeft) {
            $end = $today->addDays($daysLeft);
            app(RecordInsurance::class)($drivers[$i][0], [
                'insurer' => 'Assureur (démo)', 'policy_number' => 'DEMO-POL-'.(100 + $i),
                'starts_on' => $end->subYear()->addDay()->toDateString(), 'ends_on' => $end->toDateString(),
                'amount' => 180_000 + $i * 10_000,
            ], $owner);
        }

        // Maintenance : vidanges avec échéances, panne en cours sur le 4e taxi.
        foreach ($drivers as $i => [$vehicle]) {
            $km = $vehicle->refresh()->mileage;
            app(RecordMaintenance::class)($vehicle, [
                'type' => 'oil_change', 'performed_on' => $today->subDays(20 + $i * 5)->toDateString(), 'mileage' => $km - 2500 - $i * 400,
                'description' => 'Vidange moteur + filtre', 'garage' => 'Garage Central (démo)', 'cost' => 42_000,
                'next_due_mileage' => $km - 2500 - $i * 400 + 5000, 'next_due_on' => $today->addDays(60 - $i * 25)->toDateString(),
            ], $owner);
        }
        app(RecordMaintenance::class)($drivers[3][0], ['type' => 'repair', 'system' => 'mechanical', 'performed_on' => $today->subDays(5)->toDateString(),
            'description' => 'Remplacement embrayage', 'part_name' => 'Kit embrayage', 'garage' => 'Garage Central (démo)', 'cost' => 85_000], $owner);

        // Pièces : batterie remplacée deux fois sur le même taxi (signal d'alerte), réparations électriques et mécaniques.
        $parts = [
            [3, 'battery', 'electrical', 40, 'Batterie ne tient plus la charge', 'Batterie 70Ah', 1, 55_000],
            [3, 'battery', 'electrical', 9, 'Batterie à plat chaque matin', 'Batterie 70Ah', 1, 57_000],
            [1, 'repair', 'electrical', 25, 'Alternateur défaillant', 'Alternateur', 1, 120_000],
            [2, 'part_replacement', 'mechanical', 18, 'Freinage avant', 'Plaquettes de frein', 2, 36_000],
            [0, 'tires', 'tires', 12, 'Pneus avant usés', 'Pneu 185/65 R15', 2, 70_000],
            [2, 'repair', 'bodywork', 7, 'Rétroviseur cassé', 'Rétroviseur droit', 1, 25_000],
        ];
        foreach ($parts as [$i, $type, $system, $daysAgo, $description, $part, $quantity, $cost]) {
            app(RecordMaintenance::class)($drivers[$i][0], [
                'type' => $type, 'system' => $system, 'performed_on' => $today->subDays($daysAgo)->toDateString(),
                'description' => $description, 'part_name' => $part, 'quantity' => $quantity, 'cost' => $cost,
                'garage' => 'Garage Central (démo)',
            ], $owner);
        }
        app(ChangeVehicleStatus::class)($drivers[3][0], VehicleStatus::Broken, $owner, 'Embrayage en réparation', $today->subDays(6)->toDateString());

        // Vidange mensuelle à jour fixe : l'un des taxis est à faire dans 4 jours.
        foreach ($drivers as $i => [$vehicle]) {
            $vehicle->update([
                'oil_change_day' => min(28, max(1, $today->addDays(4 + $i * 6)->day)),
                'oil_schedule_since' => $today->subDays(2)->toDateString(),
            ]);
        }

        // Dettes de l'entreprise : prêt pour l'achat d'un taxi (12 mois, 2 échéances payées, la suivante
        // dans 5 jours) et crédit garage en 3 fois (une échéance impayée).
        $loan = app(RecordBusinessDebt::class)([
            'creditor' => 'Banque (démo)', 'purpose' => 'Achat du taxi', 'vehicle_id' => $drivers[3][0]->id,
            'principal' => 3_000_000, 'total_to_repay' => 3_300_000, 'started_on' => $today->subMonthsNoOverflow(2)->subDays(25)->toDateString(),
            'installments_count' => 12, 'first_due_on' => $today->subMonthsNoOverflow(2)->addDays(5)->toDateString(),
        ], $owner);
        foreach ([2, 1] as $monthsAgo) {
            app(RecordDebtPayment::class)($loan, ['amount' => 275_000, 'paid_on' => $today->subMonthsNoOverflow($monthsAgo)->addDays(4)->toDateString(), 'method' => PaymentMethod::BankTransfer->value], $owner);
        }
        app(RecordBusinessDebt::class)([
            'creditor' => 'Garage Central (démo)', 'purpose' => 'Réparation boîte de vitesses à crédit', 'vehicle_id' => $drivers[1][0]->id,
            'principal' => 300_000, 'started_on' => $today->subDays(40)->toDateString(),
            'installments_count' => 3, 'first_due_on' => $today->subDays(10)->toDateString(),
        ], $owner);

        // Avances, prêt et remboursements.
        $tx = app(RecordTransaction::class);
        $tx($drivers[0][1], ['type' => 'advance', 'amount' => 30_000, 'date' => $previous->start->addDays(9)->toDateString(), 'reason' => 'Frais de route'], $owner);
        $tx($drivers[2][1], ['type' => 'loan', 'amount' => 100_000, 'date' => $previous->start->addDays(14)->toDateString(), 'reason' => 'Loyer', 'due_on' => $current->endDate()], $owner);
        $tx($drivers[0][1], ['type' => 'advance', 'amount' => 50_000, 'date' => $current->start->addDays(min(17, $today->day - 1))->toDateString(), 'reason' => 'Santé'], $owner);
        $tx($drivers[2][1], ['type' => 'repayment', 'amount' => 15_000, 'date' => $current->start->addDays(min(9, $today->day - 1))->toDateString(), 'reason' => 'Remboursement espèces'], $manager);
        $tx($drivers[1][1], ['type' => 'advance', 'amount' => 25_000, 'date' => $today->toDateString(), 'reason' => 'Scolarité des enfants'], $manager); // en attente

        // Mois précédent : clôture (valide les paies) puis paiement des chauffeurs.
        Auth::setUser($owner);
        app(CloseMonth::class)($previous, $owner);
        foreach (DriverPayroll::where('period', $previous->startDate())->get() as $k => $payroll) {
            if ($payroll->remaining() > 0) {
                $amount = $k === 1 ? intdiv($payroll->remaining(), 2) : $payroll->remaining();
                app(RecordPayment::class)($payroll, $amount, PaymentMethod::MtnMomo, $current->startDate(), 'DEMO-'.$payroll->id, $owner);
            }
        }

        // Recette du jour déclarée par un chauffeur, à valider.
        app(RecordRevenue::class)(['date' => $today->toDateString(), 'vehicle_id' => $drivers[0][0]->id, 'driver_id' => $drivers[0][1]->id,
            'amount' => 45_000, 'remitted_amount' => 45_000], $drivers[0][1]->user, RevenueStatus::Declared);

        $this->command?->info('Données de démonstration créées. Mot de passe des comptes : '.self::PASSWORD);
    }
}
