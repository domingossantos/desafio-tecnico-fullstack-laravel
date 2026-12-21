<?php

namespace App\Providers;

use App\Repositories\Contracts\DepartmentRepositoryInterface;
use App\Repositories\Contracts\ExpenseRepositoryInterface;
use App\Repositories\Contracts\ProcessingAttemptRepositoryInterface;
use App\Repositories\Contracts\ReimbursementRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Implementation\DepartmentRepository;
use App\Repositories\Implementation\ExpenseRepositoryImplementation;
use App\Repositories\Implementation\ProcessingAttemptRepository;
use App\Repositories\Implementation\ReimbursementRepository;
use App\Repositories\Implementation\UserRepository;
use App\Services\Contracts\DepartmentServiceInterface;
use App\Services\Contracts\ExpenseAnalyzerInterface;
use App\Services\Contracts\ExpenseServiceInterface;
use App\Services\Contracts\ProcessingAttemptServiceInterface;
use App\Services\Contracts\ReimbursementServiceInterface;
use App\Services\Contracts\ReimbursementSubmissionServiceInterface;
use App\Services\Contracts\UserServiceInterface;
use App\Services\Implementation\DepartmentService;
use App\Services\Implementation\ExpenseAnalyzerService;
use App\Services\Implementation\ExpenseService;
use App\Services\Implementation\ProcessingAttemptService;
use App\Services\Implementation\ReimbursementService;
use App\Services\Implementation\ReimbursementSubmissionService;
use App\Services\Implementation\UserService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Interface => implementação, resolvidas pelo container.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        DepartmentRepositoryInterface::class => DepartmentRepository::class,
        ExpenseRepositoryInterface::class => ExpenseRepositoryImplementation::class,
        ProcessingAttemptRepositoryInterface::class => ProcessingAttemptRepository::class,
        ReimbursementRepositoryInterface::class => ReimbursementRepository::class,
        UserRepositoryInterface::class => UserRepository::class,

        DepartmentServiceInterface::class => DepartmentService::class,
        ExpenseServiceInterface::class => ExpenseService::class,
        ProcessingAttemptServiceInterface::class => ProcessingAttemptService::class,
        ReimbursementServiceInterface::class => ReimbursementService::class,
        ReimbursementSubmissionServiceInterface::class => ReimbursementSubmissionService::class,
        UserServiceInterface::class => UserService::class,

        // usada pelo ProcessReimbursementJob (resolvido pelo worker)
        ExpenseAnalyzerInterface::class => ExpenseAnalyzerService::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
