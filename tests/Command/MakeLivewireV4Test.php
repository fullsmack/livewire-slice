<?php
declare(strict_types=1);

namespace Tests\Command;

use Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use FullSmack\LaravelSlice\Slice;
use FullSmack\LaravelSlice\SliceRegistry;
use FullSmack\LivewireSlice\LivewireComponents;

final class MakeLivewireV4Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresLivewire(4);

        config()->set('livewire.make_command.emoji', true);

        $this->cleanupTestSlices();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestSlices();
        SliceRegistry::clear();

        parent::tearDown();
    }

    #[Test]
    #[TestWith(['blog', 'blog', 'PostList', 'post-list'], 'flat slice')]
    #[TestWith(['api/posts', 'api.posts', 'CreatePost', 'create-post'], 'nested slice')]
    #[TestWith(['blog', 'blog', 'Posts/CommentList', 'posts/comment-list'], 'nested component')]
    public function it_generates_single_file_component_in_slice_view_folder(
        string $slicePath,
        string $sliceName,
        string $componentName,
        string $expectedViewName,
    ): void
    {
        /* Arrange */
        $this->createSlice($slicePath, $sliceName);

        /* Act */
        $this->artisan('livewire:make', [
            'name' => $componentName,
            '--slice' => $sliceName,
        ])->assertSuccessful();

        /* Assert */
        $directory = dirname(base_path("src/{$slicePath}/resources/views/livewire/{$expectedViewName}"));
        $fileName = '⚡' . basename($expectedViewName) . '.blade.php';

        $this->assertFileExists("{$directory}/{$fileName}");
        $this->assertSame([$fileName], array_map(
            static fn (\SplFileInfo $file): string => $file->getFilename(),
            File::files($directory),
        ));
    }

    #[Test]
    #[TestWith(['blog', 'blog', 'Slice\Blog', 'ArchiveList', 'Slice\Blog\Livewire', 'blog::livewire.archive-list'], 'flat slice')]
    #[TestWith(['api/posts', 'api.posts', 'Slice\Api\Posts', 'EditPost', 'Slice\Api\Posts\Livewire', 'api.posts::livewire.edit-post'], 'nested slice')]
    #[TestWith(['billing', 'acme.billing', 'Acme\Billing', 'InvoiceList', 'Acme\Billing\Livewire', 'acme.billing::livewire.invoice-list'], 'custom namespace')]
    public function it_generates_class_component_with_slice_namespace_and_view(
        string $slicePath,
        string $sliceName,
        string $sliceNamespace,
        string $componentName,
        string $expectedNamespace,
        string $expectedView,
    ): void
    {
        /* Arrange */
        $this->createSlice($slicePath, $sliceName, $sliceNamespace);

        /* Act */
        $this->artisan('livewire:make', [
            'name' => $componentName,
            '--slice' => $sliceName,
            '--class' => true,
        ])->assertSuccessful();

        /* Assert */
        $classPath = base_path("src/{$slicePath}/src/Livewire/{$componentName}.php");
        $viewPath = base_path("src/{$slicePath}/resources/views/livewire/" . Str::kebab($componentName) . '.blade.php');

        $this->assertFileExists($classPath);
        $this->assertFileExists($viewPath);

        $classContent = File::get($classPath);
        $this->assertStringContainsString("namespace {$expectedNamespace};", $classContent);
        $this->assertStringContainsString("class {$componentName} extends Component", $classContent);
        $this->assertStringContainsString("view('{$expectedView}')", $classContent);
    }

    #[Test]
    public function it_generates_nested_class_component_with_nested_namespace_and_view(): void
    {
        /* Arrange */
        $this->createSlice('blog', 'blog');

        /* Act */
        $this->artisan('livewire:make', [
            'name' => 'Posts/ReplyList',
            '--slice' => 'blog',
            '--class' => true,
        ])->assertSuccessful();

        /* Assert */
        $classContent = File::get(base_path('src/blog/src/Livewire/Posts/ReplyList.php'));

        $this->assertStringContainsString('namespace Slice\Blog\Livewire\Posts;', $classContent);
        $this->assertStringContainsString("view('blog::livewire.posts.reply-list')", $classContent);
        $this->assertFileExists(base_path('src/blog/resources/views/livewire/posts/reply-list.blade.php'));
    }

    #[Test]
    public function it_renders_single_file_component_by_slice_alias(): void
    {
        /* Arrange */
        $slice = $this->createSlice('blog', 'blog');

        // Written directly: the make command registers the slice with
        // Livewire itself, which would hide a missing runtime registration.
        File::ensureDirectoryExists(base_path('src/blog/resources/views/livewire'));
        File::put(
            base_path('src/blog/resources/views/livewire/⚡latest-posts.blade.php'),
            "<?php\n\nuse Livewire\\Component;\n\nnew class extends Component {};\n?>\n\n<div>Latest posts from the blog slice</div>\n",
        );

        (new LivewireComponents())->register($slice);

        /* Act & Assert */
        Livewire::test('blog::latest-posts')
            ->assertSee('Latest posts from the blog slice');
    }

    #[Test]
    public function it_renders_generated_class_component_by_slice_alias(): void
    {
        /* Arrange */
        $slice = $this->createSlice('blog', 'blog');

        $this->artisan('livewire:make', [
            'name' => 'PopularPosts',
            '--slice' => 'blog',
            '--class' => true,
        ])->assertSuccessful();

        File::put(
            base_path('src/blog/resources/views/livewire/popular-posts.blade.php'),
            '<div>Popular posts from the blog slice</div>',
        );

        // laravel-slice registers each slice's views under the slice name.
        View::addNamespace('blog', base_path('src/blog/resources/views'));

        (new LivewireComponents())->register($slice);

        /* Act & Assert */
        Livewire::test('blog::popular-posts')
            ->assertSee('Popular posts from the blog slice');
    }

    #[Test]
    public function it_fails_for_unregistered_slice(): void
    {
        $this->artisan('livewire:make', [
            'name' => 'Orphan',
            '--slice' => 'missing',
        ])->assertFailed();
    }

    #[Test]
    public function it_falls_back_to_default_livewire_behavior_without_slice_option(): void
    {
        /* Act */
        $this->artisan('livewire:make', [
            'name' => 'DefaultWidget',
        ])->assertSuccessful();

        /* Assert */
        $this->assertFileExists(resource_path('views/components/⚡default-widget.blade.php'));
    }

    private function createSlice(string $slicePath, string $sliceName, ?string $namespace = null): Slice
    {
        $absolutePath = base_path("src/{$slicePath}");

        File::makeDirectory("{$absolutePath}/src", 0755, true);
        File::makeDirectory("{$absolutePath}/resources/views", 0755, true);

        $slice = new Slice();
        $slice->setName($sliceName);
        $slice->setPath($absolutePath);
        $slice->setNamespace($namespace ?? 'Slice\\' . implode('\\', array_map(
            Str::studly(...),
            explode('/', $slicePath),
        )));

        SliceRegistry::register($slice);

        return $slice;
    }

    private function cleanupTestSlices(): void
    {
        foreach (['blog', 'api', 'billing'] as $slice)
        {
            File::deleteDirectory(base_path("src/{$slice}"));
        }

        File::delete(resource_path('views/components/⚡default-widget.blade.php'));
    }
}
