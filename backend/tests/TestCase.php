<?php

namespace Tests;

use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected ?Tenant $tenant = null;

    protected bool $autoTenant = true;

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->autoTenant && in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            $this->withTenant();
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->app->bound(TenantContext::class)) {
            /** @var TenantContext $context */
            $context = $this->app->make(TenantContext::class);
            $context->clear();
            $context->clearDatabaseSession();
        }

        parent::tearDown();
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        if ($this->tenant !== null && $this->app->bound(TenantContext::class)) {
            /** @var TenantContext $context */
            $context = $this->app->make(TenantContext::class);
            $context->set($this->tenant);
        }

        return $response;
    }

    protected function withTenant(?Tenant $tenant = null): Tenant
    {
        $tenant ??= Tenant::factory()->create();

        $this->tenant = $tenant;

        /** @var TenantContext $context */
        $context = $this->app->make(TenantContext::class);
        $context->set($tenant);
        $context->applyDatabaseSession($tenant);

        $this->withHeader('X-Tenant-Slug', $tenant->slug);

        return $tenant;
    }

    protected function withoutTenant(): static
    {
        $this->tenant = null;

        /** @var TenantContext $context */
        $context = $this->app->make(TenantContext::class);
        $context->clear();
        $context->clearDatabaseSession();

        unset($this->defaultHeaders['X-Tenant-Slug']);

        return $this;
    }
}
