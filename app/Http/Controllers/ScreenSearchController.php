<?php

namespace App\Http\Controllers;

use App\Models\ScreenSearch;
use App\Support\Search\{ScreenIndex, SearchVocabulary};
use Illuminate\Database\QueryException;
use Illuminate\Http\{JsonResponse, Request, Response};

/** Busca de telas (Ctrl+K): entrega o índice do usuário, uma vez por página, e registra o que foi procurado (docs/BUSCA_DE_TELAS.md). */
class ScreenSearchController extends Controller
{
    public function index(Request $request, ScreenIndex $index): JsonResponse
    {
        // O registro é acessório: sem a tabela (código novo antes da migration) a busca funciona, só não aprende o que a pessoa mais usa.
        try {
            $uses = ScreenSearch::query()->where('user_id', $request->user()->id)->whereNotNull('chosen')->where('created_at', '>=', now()->subDays(90))
                ->selectRaw('chosen, count(*) as total')->groupBy('chosen')->pluck('total', 'chosen');
        } catch (QueryException $e) {
            $uses = collect();
        }

        $entries = array_map(fn (array $e) => collect($e)->except(['folder', 'activity'])->all() + ['uses' => (int) ($uses[$e['id']] ?? 0)], $index->for($request->user()));

        return response()->json(['entries' => $entries, 'vocabulary' => SearchVocabulary::toArray()])->header('Cache-Control', 'no-store, private');
    }

    public function log(Request $request): Response
    {
        $data = $request->validate([
            'term'    => ['nullable', 'string', 'max:120'],
            'results' => ['required', 'integer', 'min:0', 'max:1000'],
            'chosen'  => ['nullable', 'string', 'max:160'],
            'context' => ['nullable', 'string', 'max:160'],
        ]);

        // Número de nota, CPF ou telefone digitado na busca não fica guardado.
        $data['term'] = trim((string) preg_replace('/\d[\d.\-\/]{3,}/', '#', mb_strtolower($data['term'] ?? ''))) ?: null;

        if (!session('impersonate') && ($data['term'] !== null || !empty($data['chosen']))) {
            try {
                ScreenSearch::create($data + ['user_id' => $request->user()->id]);
            } catch (QueryException $e) {
                // ver index()
            }
        }

        return response()->noContent();
    }
}
