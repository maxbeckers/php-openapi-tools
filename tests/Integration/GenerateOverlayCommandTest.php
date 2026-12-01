<?php

declare(strict_types=1);

namespace MaxBeckers\OpenApiTools\Tests\Integration;

use MaxBeckers\OpenApiTools\Command\GenerateOverlayCommand;
use MaxBeckers\OpenApiTools\Command\OverlayCommand;
use MaxBeckers\OpenApiTools\Document\DocumentReader;
use MaxBeckers\OpenApiTools\Document\OverlayApplier;
use MaxBeckers\OpenApiTools\Document\OverlayGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateOverlayCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'openapi-generate-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory));
    }

    protected function tearDown(): void
    {
        foreach (new \DirectoryIterator($this->directory) as $file) {
            if (!$file->isDot()) {
                unlink($file->getPathname());
            }
        }
        rmdir($this->directory);
    }

    public function testGeneratedYamlAppliesToOldDocument(): void
    {
        $old = $this->put('old.json', <<<'JSON'
{"openapi":"3.1.0","info":{"version":"1.1.0","title":"Old","removed":null},"paths":{"/pets":{"get":{"summary":"Old","tags":["a","b"]}}},"a'b\\c\n":{"x":1},"":{"0":1},"types":{"scalar":"x","object":{"old":true},"array":[1,2],"empty":{}},"nestedArrays":[[1],{"k":"old"}],"same":[{"a":1,"b":2}],"nullValue":true}
JSON);
        $new = $this->put('new.json', <<<'JSON'
{"openapi":"3.1.0","info":{"version":"1.2.0","title":"New","added":false},"paths":{"/pets":{"get":{"summary":"New","tags":["b"]}},"/new":{"post":{}}},"a'b\\c\n":{"x":2},"":{"0":2},"types":{"scalar":{"new":true},"object":[],"array":null,"empty":[]},"nestedArrays":[[2],{"k":"new"}],"same":[{"b":2,"a":1}],"nullValue":null}
JSON);
        $overlay = $this->directory . DIRECTORY_SEPARATOR . 'changes.yaml';
        $result = $this->directory . DIRECTORY_SEPARATOR . 'result.json';
        $generator = new CommandTester(new GenerateOverlayCommand());
        self::assertSame(Command::SUCCESS, $generator->execute(['old' => $old, 'new' => $new, 'output' => $overlay]), $generator->getDisplay());
        $applier = new CommandTester(new OverlayCommand());
        self::assertSame(Command::SUCCESS, $applier->execute(['input' => $old, 'output' => $result, '--overlay' => [$overlay]]), $applier->getDisplay());
        $reader = new DocumentReader();
        $actual = $reader->read($result);
        self::assertEquals($reader->read($new), $actual);
        self::assertNull($actual->nullValue);
        self::assertNull($actual->types->array);
        self::assertSame([], $actual->types->object);
        self::assertSame(['b'], $actual->paths->{'/pets'}->get->tags);
        self::assertSame(2, $actual->{''}->{'0'});
        $actions = $reader->read($overlay)->actions;
        self::assertNotEmpty($actions);
        foreach ($actions as $action) {
            self::assertNotSame("$['same']", $action->target);
        }
    }

    public function testIdenticalDocumentsProduceApplicableNoOp(): void
    {
        $old = json_decode('{"a":{"x":1,"y":2},"items":[{"x":true}]}', false, 512, JSON_THROW_ON_ERROR);
        $new = json_decode('{"items":[{"x":true}],"a":{"y":2,"x":1}}', false, 512, JSON_THROW_ON_ERROR);
        $overlay = (new OverlayGenerator())->generate($old, $new);
        self::assertCount(1, $overlay->actions);
        self::assertSame('$', $overlay->actions[0]->target);
        self::assertEquals($new, (new OverlayApplier())->apply($old, $overlay));
    }

    public function testYamlInputsAndNoOpOverlayRoundTrip(): void
    {
        $old = $this->put('old.yaml', "info: {version: '1.0'}\nitems: []\n");
        $new = $this->put('new.yml', "items: []\ninfo: {version: '1.0'}\n");
        $overlay = $this->directory . DIRECTORY_SEPARATOR . 'changes.yml';
        $result = $this->directory . DIRECTORY_SEPARATOR . 'result.json';
        $generator = new CommandTester(new GenerateOverlayCommand());
        self::assertSame(Command::SUCCESS, $generator->execute(['old' => $old, 'new' => $new, 'output' => $overlay]), $generator->getDisplay());
        $applier = new CommandTester(new OverlayCommand());
        self::assertSame(Command::SUCCESS, $applier->execute(['input' => $old, 'output' => $result, '--overlay' => [$overlay]]), $applier->getDisplay());
        $reader = new DocumentReader();
        self::assertEquals($reader->read($new), $reader->read($result));
    }

    public function testInvalidInputsAndExistingOutputFailWithoutOverwriting(): void
    {
        $valid = $this->put('valid.yaml', "info: {version: '1'}\n");
        $invalid = $this->put('invalid.json', '[]');
        $existing = $this->put('existing.yml', 'preserve');
        $tester = new CommandTester(new GenerateOverlayCommand());
        $missing = $this->directory . DIRECTORY_SEPARATOR . 'missing.yaml';
        self::assertSame(Command::FAILURE, $tester->execute(['old' => $valid, 'new' => $invalid, 'output' => $missing]));
        self::assertFileDoesNotExist($missing);
        self::assertStringContainsString('document objects', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['old' => $valid, 'new' => $valid, 'output' => $existing]));
        self::assertSame('preserve', file_get_contents($existing));
        self::assertSame(Command::FAILURE, $tester->execute(['old' => $valid, 'new' => $valid, 'output' => $this->directory . DIRECTORY_SEPARATOR . 'out.json']));
        self::assertStringContainsString('.yaml or .yml', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['old' => $missing, 'new' => $valid, 'output' => $missing]));
        self::assertFileDoesNotExist($missing);
    }

    private function put(string $name, string $contents): string
    {
        $path = $this->directory . DIRECTORY_SEPARATOR . $name;
        self::assertNotFalse(file_put_contents($path, $contents));

        return $path;
    }
}
