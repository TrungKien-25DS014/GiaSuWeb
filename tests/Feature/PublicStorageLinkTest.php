<?php

namespace Tests\Feature;

use App\Support\PublicStorageLink;
use Tests\TestCase;

/** R4: public/storage phải tự được tạo / sửa để ảnh disk public tải được. */
class PublicStorageLinkTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'gsw_link_'.uniqid();
        mkdir($this->base.DIRECTORY_SEPARATOR.'target', 0755, true);
    }

    protected function tearDown(): void
    {
        $link = $this->base.DIRECTORY_SEPARATOR.'link';
        if (is_link($link)) {
            @unlink($link) || @rmdir($link);
        }
        @unlink($this->base.DIRECTORY_SEPARATOR.'target'.DIRECTORY_SEPARATOR.'a.txt');
        @rmdir($this->base.DIRECTORY_SEPARATOR.'target');
        @rmdir($this->base);
        parent::tearDown();
    }

    public function test_creates_link_and_serves_files_through_it(): void
    {
        $target = $this->base.DIRECTORY_SEPARATOR.'target';
        $link = $this->base.DIRECTORY_SEPARATOR.'link';
        file_put_contents($target.DIRECTORY_SEPARATOR.'a.txt', 'hello');

        $this->assertSame('created', PublicStorageLink::ensure($link, $target));
        $this->assertSame('hello', file_get_contents($link.DIRECTORY_SEPARATOR.'a.txt'));
    }

    public function test_is_idempotent_when_link_already_exists(): void
    {
        $target = $this->base.DIRECTORY_SEPARATOR.'target';
        $link = $this->base.DIRECTORY_SEPARATOR.'link';

        PublicStorageLink::ensure($link, $target);
        $this->assertSame('exists', PublicStorageLink::ensure($link, $target));
    }

    public function test_reports_failure_instead_of_throwing(): void
    {
        $this->assertSame('failed', PublicStorageLink::ensure(
            $this->base.DIRECTORY_SEPARATOR.'no-parent'.DIRECTORY_SEPARATOR.'x'.DIRECTORY_SEPARATOR.'link',
            $this->base.DIRECTORY_SEPARATOR.'target'
        ));
    }
}
