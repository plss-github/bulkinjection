<?php

namespace GlpiPlugin\Bulkinjection\Reader;

interface ReaderInterface
{
    /** First row (headers or generic "Column N" labels when there is no header). @return string[] */
    public function headers(): array;

    /** Number of data rows (header excluded). */
    public function count(): int;

    /**
     * Data rows, 0-based offset.
     * @return list<list<string>>
     */
    public function rows(int $offset, int $limit): array;
}
