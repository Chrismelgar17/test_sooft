<?php

namespace App\Services;

use App\Models\Service;

class CatalogService
{
    public function store(array $data): Service
    {
        $service = Service::create($data);
        return $service->fresh()->load('dependsOnProduct');
    }

    public function update(Service $service, array $data): Service
    {
        $service->update($data);
        return $service->fresh()->load('dependsOnProduct');
    }

    public function destroy(Service $service): void
    {
        $service->delete();
    }
}
