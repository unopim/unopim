<?php

namespace Webkul\Product\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\Product\Templates\RenderedValueIndexer;

#[Description('Render the template values of every product into the table the product grid searches when Elasticsearch is off')]
#[Signature('unopim:product:render-templates
                            {--chunk=500 : Products rendered per batch, from 1 to 10000}')]
class RenderTemplatesCommand extends Command
{
    private const int MAX_CHUNK = 10000;

    /**
     * Execute the console command.
     */
    public function handle(RenderedValueIndexer $indexer): int
    {
        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_CHUNK]]);

        if ($chunk === false) {
            $this->error(sprintf('The --chunk option must be a whole number from 1 to %d.', self::MAX_CHUNK));

            return self::FAILURE;
        }

        $start = microtime(true);

        $progress = $this->output->createProgressBar($indexer->countTemplatedProducts());

        $progress->start();

        $rendered = $indexer->rebuild($chunk, fn (int $count) => $progress->advance($count));

        $progress->finish();

        $this->newLine();

        $this->info(sprintf('Rendered the template values of %d product(s) in %.2f seconds.', $rendered, microtime(true) - $start));

        return self::SUCCESS;
    }
}
