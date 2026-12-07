<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\UpdateEmailTemplateRequest;
use Apex\Landlord\Core\Models\EmailTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Operator-managed email templates (central console). Edit-only: keys are wired to
// code, so operators change the copy (subject/body) but can't add or remove template
// types. Rendered + sent by App\Support\TemplatedMail.
class EmailTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), ['id', 'name', 'key', 'subject'], true) ? $request->query('sort') : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $templates = EmailTemplate::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('key', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render(config('landlord.pages.email_templates', 'Landlord/EmailTemplates/Index'), [
            'templates' => $templates,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            'rules' => UpdateEmailTemplateRequest::clientRules(),
        ]);
    }

    public function update(UpdateEmailTemplateRequest $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $data = $request->validated();

        $emailTemplate->update($data);

        return back()->with('success', "Template “{$emailTemplate->name}” was updated.");
    }
}
