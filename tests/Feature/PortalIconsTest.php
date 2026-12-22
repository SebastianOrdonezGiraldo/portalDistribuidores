<?php

namespace Tests\Feature;

use App\Modules\Shared\Support\Icon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

class PortalIconsTest extends TestCase
{
    public function test_every_icon_named_in_the_views_exists(): void
    {
        $missing = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/<x-ui\.icon name="([^"]+)"/', $file->getContents(), $icons);
            preg_match_all('/<x-ui\.sidebar-link icon="([^"]+)"/', $file->getContents(), $links);

            foreach ([...$icons[1], ...$links[1], ...array_map(fn ($name) => $name.'-active', $links[1])] as $name) {
                if (! Icon::exists($name)) {
                    $missing[] = $file->getRelativePathname().': '.$name;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_icon_is_decorative_and_keeps_the_given_classes(): void
    {
        $html = Blade::render('<x-ui.icon name="cart" class="h-5 w-5" x-show="open" />');

        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('class="h-5 w-5"', $html);
        $this->assertStringContainsString('x-show="open"', $html);
        $this->assertStringContainsString('<path', $html);
    }

    public function test_unknown_icon_fails_instead_of_showing_nothing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Icon::paths('../secret');
    }
}
