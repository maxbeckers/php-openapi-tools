<?php

declare(strict_types=1);

namespace MaxBeckers\OpenApiTools\Command;

use MaxBeckers\OpenApiTools\Document\DocumentReader;
use MaxBeckers\OpenApiTools\Document\OverlayGenerator;
use MaxBeckers\YamlParser\YamlDumper;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'overlay:generate', description: 'Generate an overlay from old and new OpenAPI documents')]
final class GenerateOverlayCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('old', InputArgument::REQUIRED, 'Old OpenAPI document path');
        $this->addArgument('new', InputArgument::REQUIRED, 'New OpenAPI document path');
        $this->addArgument('output', InputArgument::REQUIRED, 'New YAML overlay path');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $destination = (string) $input->getArgument('output');
            if (!in_array(strtolower(pathinfo($destination, PATHINFO_EXTENSION)), ['yaml', 'yml'], true)) {
                throw new \InvalidArgumentException('Overlay output must use a .yaml or .yml extension.');
            }
            $reader = new DocumentReader();
            $old = $reader->read((string) $input->getArgument('old'));
            $new = $reader->read((string) $input->getArgument('new'));
            if (!$old instanceof \stdClass || !$new instanceof \stdClass) {
                throw new \InvalidArgumentException('Both inputs must be OpenAPI document objects.');
            }
            $overlay = (new OverlayGenerator())->generate($old, $new);
            $contents = (new YamlDumper())->dump($overlay);
            $stream = @fopen($destination, 'xb');
            if ($stream === false) {
                throw new \RuntimeException('Unable to create output; it must not already exist: ' . $destination);
            }
            try {
                if (fwrite($stream, $contents) !== strlen($contents)) {
                    throw new \RuntimeException('Unable to write complete output: ' . $destination);
                }
            } finally {
                fclose($stream);
            }
            $output->writeln('<info>Overlay written.</info>');

            return Command::SUCCESS;
        } catch (\RuntimeException | \InvalidArgumentException | \JsonException $exception) {
            $output->writeln('<error>Overlay generation failed: ' . OutputFormatter::escape($exception->getMessage()) . '</error>');

            return Command::FAILURE;
        }
    }
}
