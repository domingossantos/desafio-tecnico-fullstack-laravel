<?php

namespace App\Services\Contracts;

use App\DTOs\ExpenseAnalysisDTO;
use Carbon\CarbonInterface;

interface ExpenseAnalyzerInterface
{
    public function analyze(iterable $expenses, CarbonInterface $processedAt): ExpenseAnalysisDTO;

}
