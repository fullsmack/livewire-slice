<?php
declare(strict_types=1);

namespace FullSmack\LivewireSlice;

use FullSmack\LaravelSlice\Slice;
use FullSmack\LaravelSlice\Extension;

class LivewireComponents implements Extension
{
    public function register(Slice $slice): void
    {
        app(\FullSmack\LivewireSlice\LivewireSliceRegistry::class)
            ->register($slice);

        $this->registerWithLivewireFinder($slice);
    }

    /**
     * Livewire v4 resolves "slice::component" names through its Finder,
     * which also covers single-file and multi-file components. Livewire v3
     * has no Finder and relies on the missing-component resolver instead.
     */
    private function registerWithLivewireFinder(Slice $slice): void
    {
        if (! class_exists('Livewire\\Finder\\Finder'))
        {
            return;
        }

        $register = static function (object $finder) use ($slice): void
        {
            $locator = app(LivewireComponentLocator::class);
            $viewPath = $locator->viewPathForSlice($slice);

            $finder->addNamespace(
                $slice->name(),
                viewPath: $viewPath,
                classNamespace: $locator->classNamespaceForSlice($slice),
                classPath: $locator->classPathForSlice($slice),
                classViewPath: $viewPath,
            );
        };

        if (app()->resolved('livewire.finder'))
        {
            $register(app('livewire.finder'));

            return;
        }

        app()->afterResolving('livewire.finder', $register);
    }
}
