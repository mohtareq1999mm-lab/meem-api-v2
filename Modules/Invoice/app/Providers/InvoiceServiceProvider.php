<?php

namespace Modules\Invoice\Providers;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;
use Modules\Invoice\Services\InvoiceSnapshotValidator;
use Modules\Invoice\Services\Validators\CurrencyValidator;
use Modules\Invoice\Services\Validators\FinancialInvariantValidator;
use Modules\Invoice\Services\Validators\MetadataValidator;
use Modules\Invoice\Services\Validators\MoneyValidator;
use Modules\Invoice\Services\Validators\SnapshotVersionValidator;
use Modules\Invoice\Services\Validators\StructureValidator;
use Nwidart\Modules\Support\ModuleServiceProvider;

class InvoiceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Invoice';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'invoice';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Snapshot rule set, in the legacy order: structure first (every later rule may index keys), then the
        // version, money, currency, financial-invariant and metadata rules.
        $this->app->bind(InvoiceSnapshotValidator::class, fn (): InvoiceSnapshotValidator => new InvoiceSnapshotValidator([
            $this->app->make(StructureValidator::class),
            $this->app->make(SnapshotVersionValidator::class),
            $this->app->make(MoneyValidator::class),
            $this->app->make(CurrencyValidator::class),
            $this->app->make(FinancialInvariantValidator::class),
            $this->app->make(MetadataValidator::class),
        ]));

        $this->app->singleton(SnapshotValidatorInterface::class, StructureValidator::class);
    }
}
