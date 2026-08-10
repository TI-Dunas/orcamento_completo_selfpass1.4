<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use App\Models\PrintSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PrintJobController extends Controller
{
    private const MONTH_NAMES = [
        '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril',
        '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto',
        '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro',
    ];

    /**
     * Página de acompanhamento de impressões: total de páginas por mês, por
     * usuário e por impressora, com filtro de período, usuário e impressora.
     */
    public function index(Request $request)
    {
        $filters = $this->resolveFilters($request);
        $data = $this->buildStatistics($filters);

        $availableUsers = PrintJob::whereNotNull('user_name')->distinct()->orderBy('user_name')->pluck('user_name');
        $availablePrinters = PrintJob::whereNotNull('printer_name')->distinct()->orderBy('printer_name')->pluck('printer_name');

        $costPerPage = (float) (PrintSetting::first()->cost_per_page ?? 0);

        return view('prints.index', array_merge($data, $filters, [
            'availableUsers' => $availableUsers,
            'availablePrinters' => $availablePrinters,
            'costPerPage' => $costPerPage,
        ]));
    }

    /**
     * Salva o valor por página, usado para calcular automaticamente o
     * valor total gasto com impressão nas estatísticas. É um único valor
     * global, aplicado a toda e qualquer impressão registrada.
     */
    public function updateCost(Request $request)
    {
        $data = $request->validate([
            'cost_per_page' => ['required', 'numeric', 'min:0'],
        ]);

        $setting = PrintSetting::first() ?? new PrintSetting();
        $setting->cost_per_page = $data['cost_per_page'];
        $setting->save();

        return back()->with('status', 'Valor por página salvo com sucesso.');
    }

    /**
     * Relatório em PDF com o mesmo filtro da página de impressões.
     */
    public function report(Request $request)
    {
        $filters = $this->resolveFilters($request);
        $data = $this->buildStatistics($filters);

        $pdf = Pdf::loadView('prints.report', array_merge($data, $filters));

        return $pdf->download('relatorio-impressoes-' . now()->format('Y-m-d') . '.pdf');
    }

    /**
     * Endpoint que recebe os registros de impressão enviados pelo script do
     * servidor Windows. Não usa login/sessão (é chamado por uma tarefa
     * agendada, não por um navegador) - em vez disso, exige um token
     * compartilhado no cabeçalho "X-Print-Ingest-Token", gerado
     * automaticamente na primeira subida do container (veja
     * storage/app/print_ingest_token.txt).
     *
     * Espera um JSON no formato:
     * {
     *   "source_computer": "SERVIDOR-PRINT01",
     *   "jobs": [
     *     {
     *       "printer_name": "HP LaserJet - 2 Andar",
     *       "user_name": "joao.silva",
     *       "document_name": "relatorio.docx",
     *       "pages": 3,
     *       "copies": 1,
     *       "color": false,
     *       "printed_at": "2026-08-01 14:32:00",
     *       "event_record_id": "48213"
     *     }
     *   ]
     * }
     */
    public function store(Request $request)
    {
        $token = Storage::disk('local')->exists('print_ingest_token.txt')
            ? trim(Storage::disk('local')->get('print_ingest_token.txt'))
            : null;

        abort_if(!$token || $request->header('X-Print-Ingest-Token') !== $token, 401, 'Token inválido.');

        $data = $request->validate([
            'source_computer' => ['nullable', 'string', 'max:255'],
            'jobs' => ['required', 'array'],
            'jobs.*.printer_name' => ['required', 'string', 'max:255'],
            'jobs.*.user_name' => ['nullable', 'string', 'max:255'],
            'jobs.*.document_name' => ['nullable', 'string', 'max:255'],
            'jobs.*.pages' => ['nullable', 'integer', 'min:0'],
            'jobs.*.copies' => ['nullable', 'integer', 'min:0'],
            'jobs.*.color' => ['nullable', 'boolean'],
            'jobs.*.printed_at' => ['required', 'date'],
            'jobs.*.event_record_id' => ['nullable', 'string', 'max:255'],
        ]);

        $sourceComputer = $data['source_computer'] ?? null;
        $criados = 0;
        $ignorados = 0;

        foreach ($data['jobs'] as $job) {
            $atributos = [
                'printer_name' => $job['printer_name'],
                'user_name' => $job['user_name'] ?? null,
                'document_name' => $job['document_name'] ?? null,
                'pages' => $job['pages'] ?? 1,
                'copies' => $job['copies'] ?? 1,
                'color' => $job['color'] ?? null,
                'source_computer' => $sourceComputer,
                'printed_at' => $job['printed_at'],
            ];

            if (!empty($job['event_record_id'])) {
                // Evita duplicar o mesmo evento se o script reenviar a
                // mesma janela de tempo (ex: após uma falha de rede).
                $existente = PrintJob::where('source_computer', $sourceComputer)
                    ->where('event_record_id', $job['event_record_id'])
                    ->exists();

                if ($existente) {
                    $ignorados++;
                    continue;
                }

                $atributos['event_record_id'] = $job['event_record_id'];
            }

            PrintJob::create($atributos);
            $criados++;
        }

        return response()->json(['criados' => $criados, 'ignorados_duplicados' => $ignorados]);
    }

    private function resolveFilters(Request $request): array
    {
        return [
            'dateFrom' => $request->query('date_from', ''),
            'dateTo' => $request->query('date_to', ''),
            'userName' => $request->query('user_name', ''),
            'printerName' => $request->query('printer_name', ''),
        ];
    }

    /**
     * Calcula o valor (R$) de um trabalho de impressão, usando o valor por
     * página único cadastrado nas configurações. Multiplica páginas x
     * cópias x valor por página.
     */
    private function jobCost(PrintJob $job, float $costPerPage): float
    {
        return $costPerPage * $job->pages * max(1, $job->copies);
    }

    private function buildStatistics(array $filters): array
    {
        ['dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'userName' => $userName, 'printerName' => $printerName] = $filters;

        $jobs = PrintJob::query()
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('printed_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('printed_at', '<=', $dateTo))
            ->when($userName !== '', fn ($query) => $query->where('user_name', $userName))
            ->when($printerName !== '', fn ($query) => $query->where('printer_name', $printerName))
            ->orderBy('printed_at', 'desc')
            ->get();

        $costPerPage = (float) (PrintSetting::first()->cost_per_page ?? 0);

        $totalPaginas = (int) $jobs->sum(fn ($job) => $job->pages * max(1, $job->copies));
        $totalTrabalhos = $jobs->count();
        $totalValor = $jobs->sum(fn ($job) => $this->jobCost($job, $costPerPage));

        $grouped = $jobs->groupBy(fn ($job) => $job->printed_at->format('Y'));

        $years = [];

        foreach ($grouped->sortKeysDesc() as $year => $jobsOfYear) {
            $months = $jobsOfYear
                ->groupBy(fn ($job) => $job->printed_at->format('m'))
                ->map(fn ($group) => (int) $group->sum(fn ($job) => $job->pages * max(1, $job->copies)))
                ->sortKeysDesc();

            $users = $jobsOfYear
                ->groupBy(fn ($job) => $job->user_name ?: 'Não identificado')
                ->map(fn ($group) => [
                    'trabalhos' => $group->count(),
                    'paginas' => (int) $group->sum(fn ($job) => $job->pages * max(1, $job->copies)),
                    'valor' => $group->sum(fn ($job) => $this->jobCost($job, $costPerPage)),
                ])
                ->sortByDesc('paginas');

            $printers = $jobsOfYear
                ->groupBy(fn ($job) => $job->printer_name ?: 'Não identificada')
                ->map(fn ($group) => [
                    'trabalhos' => $group->count(),
                    'paginas' => (int) $group->sum(fn ($job) => $job->pages * max(1, $job->copies)),
                    'valor' => $group->sum(fn ($job) => $this->jobCost($job, $costPerPage)),
                ])
                ->sortByDesc('paginas');

            $years[$year] = [
                'paginas' => (int) $jobsOfYear->sum(fn ($job) => $job->pages * max(1, $job->copies)),
                'valor' => $jobsOfYear->sum(fn ($job) => $this->jobCost($job, $costPerPage)),
                'months' => $months,
                'users' => $users,
                'printers' => $printers,
            ];
        }

        return [
            'years' => $years,
            'totalPaginas' => $totalPaginas,
            'totalTrabalhos' => $totalTrabalhos,
            'totalValor' => $totalValor,
            'monthNames' => self::MONTH_NAMES,
            'jobs' => $jobs,
        ];
    }
}
