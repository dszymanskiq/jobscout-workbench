<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class CoverLetterTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_upload_and_pdf_preview_are_private_to_the_owner(): void
    {
        $disk = Storage::fake('local');
        Http::fake(['*/forms/libreoffice/convert' => Http::response('%PDF-1.7')]);
        $owner = User::factory()->create();

        $this->post(route('settings.template.store'))->assertRedirectToRoute('login');
        $this->get(route('settings.template.preview'))->assertRedirectToRoute('login');

        $this->actingAs($owner)->withoutVite()->post(route('settings.template.store'), [
            'template' => $this->docx('${cover_letter}'),
        ])->assertRedirectToRoute('settings.edit');

        $disk->assertExists("cover-letter-templates/{$owner->id}.docx");
        $this->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page->where('hasTemplate', true));
        $this->get(route('settings.template.preview'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertContent('%PDF-1.7');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/forms/libreoffice/convert')
            && str_contains($request->body(), 'filename="cover-letter.docx"'));

        $this->actingAs(User::factory()->create())->get(route('settings.template.preview'))->assertNotFound();
        $this->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page->where('hasTemplate', false));
    }

    public function test_invalid_template_replacements_preserve_the_saved_file(): void
    {
        $disk = Storage::fake('local');
        $owner = User::factory()->create();
        $path = "cover-letter-templates/{$owner->id}.docx";

        $this->actingAs($owner)->from(route('settings.edit'));
        $this->post(route('settings.template.store'), ['template' => $this->docx('${cover_letter}')])
            ->assertSessionHasNoErrors();
        $original = $disk->get($path);

        $this->post(route('settings.template.store'), ['template' => $this->docx('No placeholder')])
            ->assertSessionHasErrors('template');
        $this->post(route('settings.template.store'), ['template' => UploadedFile::fake()->createWithContent('invalid.docx', 'Invalid ZIP')])
            ->assertSessionHasErrors('template');

        $this->assertSame($original, $disk->get($path));
    }

    private function docx(string $text): UploadedFile
    {
        $document = new PhpWord;
        $document->addSection()->addText($text);
        $path = tempnam(sys_get_temp_dir(), 'test-docx-');

        try {
            $document->save($path, 'Word2007');

            return UploadedFile::fake()->createWithContent('template.docx', File::get($path));
        } finally {
            File::delete($path);
        }
    }
}
