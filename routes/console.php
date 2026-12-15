<?php

use App\Models\AuditLog;
use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\User;
use App\Notifications\Alert;
use App\Notifications\MorningSummary;
use App\Services\Channels\ChannelSync;
use App\Services\Purchasing\MorningReport;
use App\Services\Purchasing\Reorder;
use App\Services\Shopify\ShopifyClient;
use App\Services\Stock\CycleCount;
use App\Services\Stock\LossWatch;
use App\Services\Walmart\WalmartClient;
use App\Services\Walmart\WalmartSync;
use App\Support\Settings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shopify:webhooks', function (ShopifyClient $shopify) {
    if (! $shopify::enabled()) {
        return $this->error('Set SHOPIFY_STORE, SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET in .env first.');
    }
    $shopify->subscribeToInventoryUpdates(route('shopify.webhook'));
    $this->info('Shopify will now send stock changes to '.route('shopify.webhook'));
})->purpose('Ask Shopify to send stock changes to this app');

Artisan::command('walmart:sync', function (WalmartSync $sync) {
    $branch = Branch::where('walmart_linked', true)->first();
    if (! WalmartClient::enabled() || ! $branch) {
        return $this->warn('Walmart is not set up: add WALMART_CLIENT_ID and WALMART_CLIENT_SECRET, then link a branch.');
    }
    [$recorded, $problems] = $sync->importOrders($branch);
    $different = $sync->checkQuantities($branch);
    $this->info("Recorded {$recorded} Walmart sales. {$problems} order lines need a look. {$different} products differ from Walmart.");
})->purpose('Bring in Walmart orders and compare stock with Walmart');

Schedule::command('walmart:sync')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('db:backup {--keep= : Days of backups to keep (default: Settings, Backup)}', function () {
    $connection = config('database.default');
    if (config("database.connections.{$connection}.driver") !== 'sqlite') {
        return $this->error('db:backup only knows SQLite. Use your database host\'s backups.');
    }

    $dir = storage_path('app/private/backups');
    File::ensureDirectoryExists($dir, 0700);
    $copy = $dir.'/smartbox-'.now(config('app.shop_timezone'))->format('Y-m-d-His').'.sqlite';

    // VACUUM INTO makes a consistent copy even while people are recording stock.
    DB::statement('VACUUM INTO ?', [$copy]);
    $check = (new PDO('sqlite:'.$copy))->query('PRAGMA integrity_check')->fetchColumn();
    if ($check !== 'ok') {
        File::delete($copy);

        return $this->error("The copy failed its check ({$check}). Nothing was kept.");
    }

    $in = fopen($copy, 'rb');
    $out = gzopen($copy.'.gz', 'wb9');
    stream_copy_to_stream($in, $out);
    fclose($in);
    gzclose($out);
    File::delete($copy);
    chmod($copy.'.gz', 0600);

    $old = collect(File::glob($dir.'/smartbox-*.sqlite.gz'))
        ->filter(fn ($file) => File::lastModified($file) < now()->subDays((int) ($this->option('keep') ?? Settings::get('backup.keep_days')))->getTimestamp());
    File::delete($old->all());

    $this->info('Saved '.$copy.'.gz ('.number_format(filesize($copy.'.gz') / 1024).' KB). Removed '.$old->count().' old backups.');
})->purpose('Copy the database to storage/app/private/backups');

Schedule::command('db:backup')->dailyAt('03:00')->timezone(config('app.shop_timezone'));

Artisan::command('channels:sync', function (ChannelSync $sync) {
    foreach (ChannelConnection::all() as $connection) {
        if (! $connection->marketplace()->enabled()) {
            continue;
        }
        try {
            $sync->refreshTokens($connection);
            if (! $connection->listings_synced_at?->isAfter(now()->subHour())) {
                $sync->matchListings($connection);
            }
            [$recorded, $waiting] = $sync->importOrders($connection);
            $connection->update(['last_error' => null]);
            $this->info("{$connection->label()}: recorded {$recorded} sales, {$waiting} order lines need a look.");
        } catch (Throwable $e) {
            $error = str($e->getMessage())->limit(250)->toString();
            // Alert once per new error, not every 15 minutes while it lasts.
            if ($connection->last_error !== $error) {
                Alert::toPermission('channels.manage', "{$connection->label()} sync failed", $error, route('channels.index'), 'critical');
            }
            $connection->update(['last_error' => $error]);
            $this->error("{$connection->label()}: {$e->getMessage()}");
        }
    }
})->purpose('Renew marketplace tokens, match listings and bring in orders');

Schedule::command('channels:sync')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('inventory:reorder', function (Reorder $reorder) {
    if (Settings::get('reorder.auto_points')) {
        $this->info('Reorder points changed: '.$reorder->updatePoints());
    }
    if (Settings::get('reorder.draft_orders')) {
        [$drafts, $noSupplier] = $reorder->draftOrders();
        $this->info("Draft orders made: {$drafts->count()}. Products to reorder with no supplier: {$noSupplier}.");
    }
})->purpose('Set reorder points from sales and make draft purchase orders (see Settings, Reordering)');

// Before the shop opens, so the drafts are waiting.
Schedule::command('inventory:reorder')->dailyAt('06:00')->timezone(config('app.shop_timezone'))->withoutOverlapping();

Artisan::command('inventory:morning', function (MorningReport $report) {
    $this->info('Orders that became late: '.$report->alertNewlyLate());
    // Once a week, over the week just gone.
    if (today(config('app.shop_timezone'))->isMonday() && Settings::get('alerts.unusual_loss')) {
        $this->info('Branches with unusual losses: '.app(LossWatch::class)->alert());
    }
    if (Settings::get('alerts.morning_summary')) {
        // People who see every branch and its sales.
        $people = User::permission('reports.view')->active()->with('roles')->get()->filter->seesAllBranches();
        Notification::send($people, new MorningSummary($report->summary()));
        $this->info('Summary sent to '.$people->count().' '.str('person')->plural($people->count()).'.');
    }
})->purpose('Alert late purchase orders and email the morning summary');

// After inventory:reorder, so the summary counts this morning's drafts.
Schedule::command('inventory:morning')->dailyAt('07:00')->timezone(config('app.shop_timezone'))->withoutOverlapping();

Artisan::command('inventory:cycle-count', function (CycleCount $cycle) {
    if (! Settings::get('stock.cycle_daily')) {
        return $this->info('Daily counts are off (Settings, Stock).');
    }
    foreach (Branch::all() as $branch) {
        try {
            $take = $cycle->start($branch, null);
        } catch (ValidationException $e) {
            $this->line(collect($e->errors())->flatten()->first());

            continue;
        }
        $lines = $take->lines()->count();
        // The people who count there; owners see it on the Stock take page.
        Notification::send(User::permission('stock_takes.view')->active()->where('branch_id', $branch->id)->get(), new Alert(
            "Today's count at {$branch->name}", "{$lines} ".str('product')->plural($lines).' to count. Scan or search each one and type what is on the shelf.',
            route('stock-takes.show', $take), 'info'));
        $this->info("{$branch->name}: {$take->number()} with {$lines} products.");
    }
})->purpose('Start a small stock take of the products due at each branch (see Settings, Stock)');

// After the reorder job, before the shop opens.
Schedule::command('inventory:cycle-count')->dailyAt('06:30')->timezone(config('app.shop_timezone'))->withoutOverlapping();

// Read alerts older than 90 days are not needed any more.
Schedule::call(fn () => DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', now()->subDays(90))->delete())
    ->daily()->name('prune-read-alerts');
// The activity log keeps two years.
Schedule::call(fn () => AuditLog::where('created_at', '<', now()->subDays(AuditLog::KEEP_DAYS))->delete())->daily()->name('prune-activity-log');
