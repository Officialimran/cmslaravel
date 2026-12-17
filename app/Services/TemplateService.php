<?php

namespace App\Services;

use App\Models\Template;
use Illuminate\Support\Arr;

class TemplateService
{
    /**
     * Create a new class instance.
     */
    public function create(array $data): Template
    {
        return Template::create($data);
    }

    public function update(Template $template, array $data): Template
    {
        $template->update($data);
        return $template->fresh();
    }

    public function delete(Template $template): void
    {
        $template->delete();
    }
}
