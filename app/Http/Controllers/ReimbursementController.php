<?php

namespace App\Http\Controllers;

use App\DTOs\ReimbursementDTO;
use App\Enums\RequestStatus;
use App\Http\Requests\Reimbursement\IndexReimbursementRequest;
use App\Http\Requests\Reimbursement\StoreReimbursementRequest;
use App\Http\Requests\Reimbursement\UpdateReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Services\Contracts\ReimbursementServiceInterface;
use App\Services\Contracts\ReimbursementSubmissionServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReimbursementController extends Controller
{
    private ReimbursementServiceInterface $reimbursementService;
    private ReimbursementSubmissionServiceInterface $submissionService;
    public function __construct(ReimbursementServiceInterface $reimbursementService, ReimbursementSubmissionServiceInterface $submissionService){
        $this->reimbursementService = $reimbursementService;
        $this->submissionService = $submissionService;
    }

    /** Tela de listagem (os dados vêm por fetch: list). */
    public function index()
    {
        return view('reimbursements.index');
    }

    /** Wizard: novo rascunho ou retomada de um rascunho existente. */
    public function wizard(?int $id = null)
    {
        if ($id !== null) {
            $reimbursement = $this->reimbursementService->findById($id); // 404 se for de outro usuário
            if ($reimbursement->status !== RequestStatus::DRAFT) {
                return redirect()->route('pages.details', $id); // já enviada: não edita mais
            }
        }

        $user = auth()->user();

        return view('reimbursements.wizard', [
            'reimbursementId' => $id,
            'applicant' => [
                'name' => $user->name,
                'email' => $user->email,
                'cpf' => $this->maskCpf($user->cpf),
            ],
        ]);
    }

    /** Tela de detalhes e acompanhamento. */
    public function details(int $id)
    {
        $this->reimbursementService->findById($id); // 404 se for de outro usuário

        return view('reimbursements.details', ['reimbursementId' => $id]);
    }

    /** CPF só aparece mascarado na tela: ***.***.247-25 */
    private function maskCpf(?string $cpf): string
    {
        return $cpf ? '***.***.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2) : '—';
    }

    /**
     * @param IndexReimbursementRequest $request
     * @return JsonResponse
     */
    public function list(IndexReimbursementRequest $request): JsonResponse
    {
        $dto = ReimbursementDTO::fromArray(
            $request->validated()
            + ['user_id' => auth()->id()]
        );

        return response()->json($this->reimbursementService->list($dto));
    }

    /**
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        Gate::authorize('view', ReimbursementRequest::findOrFail($id));

        return response()->json($this->reimbursementService->findById($id)->load('attempts'));
    }

    /**
     * @param StoreReimbursementRequest $request
     * @return JsonResponse
     */
    public function create(StoreReimbursementRequest $request): JsonResponse
    {
        $dto = ReimbursementDTO::fromArray(
            $request->validated()
            + ['user_id' => auth()->id()]
        );

        return response()->json($this->reimbursementService->create($dto), 201);
    }

    /**
     * @param int $id
     * @param UpdateReimbursementRequest $request
     * @return JsonResponse
     */
    public function update(int $id, UpdateReimbursementRequest $request): JsonResponse
    {
        $dto = ReimbursementDTO::fromArray($request->validated());

        return response()->json($this->reimbursementService->update($dto, $id));
    }

    /**
     * @param int $id
     * @return Response
     */
    public function delete(int $id): Response
    {
        Gate::authorize('delete', ReimbursementRequest::findOrFail($id));

        $this->reimbursementService->delete($id);

        return response()->noContent();
    }

    /** Valida no servidor uma etapa do wizard (1 a 3) sobre o rascunho salvo. */
    public function validateStep(int $id, int $step): JsonResponse
    {
        Gate::authorize('submit', ReimbursementRequest::findOrFail($id));

        return response()->json($this->submissionService->validateStep($id, $step));
    }

    /** Envia o rascunho para processamento. 202: aceito, será processado pela fila. */
    public function submit(int $id): JsonResponse
    {
        Gate::authorize('submit', ReimbursementRequest::findOrFail($id));

        return response()->json($this->submissionService->submit($id), 202);
    }

    /** Reprocessa uma solicitação com falha definitiva. */
    public function reprocess(int $id): JsonResponse
    {
        Gate::authorize('reprocess', ReimbursementRequest::findOrFail($id));

        return response()->json($this->submissionService->reprocess($id), 202);
    }
}
