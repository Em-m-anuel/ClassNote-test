<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use App\Models\AuditLog;

abstract class BaseController extends Controller
{
    protected $model;
    protected $relationsToCheck = [];
    protected $defaultWith = [];
    protected $pivotRelations = [];
    protected $allowedWith = [];
    protected $maxWithRelations = 5;
    protected $maxWithDepth = 2;
    protected $filterCallbacks = [];

    public function index(Request $request)
    {
        $query = $this->model::query();

        if ($this->hasActiveColumn() && !$request->has('filter.active')) {
            $query->where('active', 1);
        }

        $query = $this->applyFilters($query, $request);

        if ($request->has('with')) {
            $relations = $this->parseWith($request->with);
            if (!empty($relations)) {
                $query->with($relations);
            }
        }

        return response()->json($query->get());
    }

    public function show(Request $request, $id)
    {
        $query = $this->model::query();

        if ($request->has('with')) {
            $relations = $this->parseWith($request->with);
            if (!empty($relations)) {
                $query->with($relations);
            }
        }

        $item = $query->find($id);

        if (!$item) {
            return response()->json(['message' => 'Non trouvé'], 404);
        }

        return response()->json($item);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $pivotData = $this->extractPivotData($request);

        $item = $this->model::create($data);

        $this->savePivotRelations($item, $pivotData);
        $this->logAudit('CREATE', $item);

        if (!empty($this->defaultWith)) {
            $item->load($this->defaultWith);
        }

        return response()->json(['message' => 'Créé avec succès', 'data' => $item], 201);
    }

    public function update(Request $request, $id)
    {
        $item = $this->model::find($id);

        if (!$item) {
            return response()->json(['message' => 'Non trouvé'], 404);
        }

        $anciennesValeurs = $item->toArray();
        $data = $this->validateData($request, $id);
        $pivotData = $this->extractPivotData($request);

        $item->update($data);
        $this->updatePivotRelations($item, $pivotData);
        $this->logAudit('UPDATE', $item, $anciennesValeurs);

        if (!empty($this->defaultWith)) {
            $item->load($this->defaultWith);
        }

        return response()->json(['message' => 'Mis à jour', 'data' => $item]);
    }

    public function destroy($id)
    {
        $item = $this->model::find($id);

        if (!$item) {
            return response()->json(['message' => 'Non trouvé'], 404);
        }

        foreach ($this->relationsToCheck as $relation) {
            if ($item->$relation()->exists()) {
                if (isset($item->active) && !$item->active) {
                    return response()->json(['message' => 'Déjà désactivé']);
                }
                if (isset($item->active)) {
                    $item->active = 0;
                    $item->save();
                    $this->logAudit('DEACTIVATE', $item);
                    return response()->json(['message' => 'Désactivé car utilisé']);
                }
                return response()->json(['message' => 'Impossible de supprimer (utilisé)'], 400);
            }
        }

        $this->logAudit('DELETE', $item);
        $item->delete();

        return response()->json(['message' => 'Supprimé définitivement']);
    }

    // -------------------------------------------------------
    // AUDIT (requis par le CDC section 8.2)
    // -------------------------------------------------------
    protected function logAudit(string $action, $item, array $anciennesValeurs = [])
    {
        try {
            AuditLog::create([
                'id_utilisateur'    => Auth::id(),
                'action'            => $action,
                'table_name'        => $item->getTable(),
                'id_enregistrement' => $item->getKey(),
                'anciennes_valeurs' => !empty($anciennesValeurs) ? $anciennesValeurs : null,
                'nouvelles_valeurs' => $item->toArray(),
                'ip_address'        => request()->ip(),
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur audit log : ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------
    // FILTRES
    // -------------------------------------------------------
protected function applyFilters($query, Request $request)
{
    // ✅ Supporte BOTH formats: ?filter[id]=X et ?id=X
    $filters = $request->has('filter')
        ? $request->filter
        : $request->only(array_keys($this->filterCallbacks));

    if (empty($filters)) {
        return $query;
    }

    foreach ($filters as $key => $value) {
        if (!isset($this->filterCallbacks[$key]) || $value === null || $value === '') {
            continue;
        }
        $method = $this->filterCallbacks[$key];
        if (method_exists($this, $method)) {
            $query = $this->$method($query, $value);
        }
    }

    return $query;
}

    protected function filterByActive($query, $value)
    {
        return $query->where('active', $value);
    }

    protected function filterByLibelle($query, $value)
    {
        return $query->where('libelle', 'like', '%' . $value . '%');
    }

    // -------------------------------------------------------
    // WITH (chargement des relations)
    // -------------------------------------------------------
    protected function parseWith($withParam)
    {
        $relations = explode(',', $withParam);

        if (count($relations) > $this->maxWithRelations) {
            Log::warning('Trop de relations demandées', ['relations' => $relations, 'ip' => request()->ip()]);
            return [];
        }

        $validRelations = [];
        foreach ($relations as $relation) {
            $relation = trim($relation);
            if (substr_count($relation, '.') >= $this->maxWithDepth) {
                continue;
            }
            if (in_array($relation, $this->allowedWith)) {
                $validRelations[] = $relation;
            }
        }

        return $validRelations;
    }

    // -------------------------------------------------------
    // PIVOT (many-to-many)
    // -------------------------------------------------------
    protected function extractPivotData(Request $request)
    {
        $pivotData = [];
        foreach ($this->pivotRelations as $relation => $pivotFields) {
            $inputKey = $relation . '_ids';
            if ($request->has($inputKey)) {
                $ids = $request->$inputKey;
                $pivotData[$relation] = [];
                if (is_array($ids) && !empty($ids)) {
                    foreach ($ids as $index => $id) {
                        $pivotItem = ['id' => $id];
                        foreach ($pivotFields as $field) {
                            $fieldKey = $relation . '_' . $field;
                            if ($request->has($fieldKey)) {
                                $values = $request->$fieldKey;
                                $pivotItem[$field] = is_array($values) ? ($values[$index] ?? null) : $values;
                            }
                        }
                        $pivotData[$relation][$id] = $pivotItem;
                    }
                }
            }
        }
        return $pivotData;
    }

    protected function savePivotRelations($item, array $pivotData)
    {
        foreach ($pivotData as $relation => $relations) {
            if (method_exists($item, $relation)) {
                $attachData = [];
                foreach ($relations as $id => $data) {
                    $pivotValues = array_filter($data, fn($k) => $k !== 'id', ARRAY_FILTER_USE_KEY);
                    $attachData[$id] = !empty($pivotValues) ? $pivotValues : [];
                }
                $item->$relation()->attach($attachData);
            }
        }
    }

    protected function updatePivotRelations($item, array $pivotData)
    {
        foreach ($pivotData as $relation => $relations) {
            if (method_exists($item, $relation)) {
                $syncData = [];
                foreach ($relations as $id => $data) {
                    $pivotValues = array_filter($data, fn($k) => $k !== 'id', ARRAY_FILTER_USE_KEY);
                    $syncData[$id] = !empty($pivotValues) ? $pivotValues : [];
                }
                $item->$relation()->sync($syncData);
            }
        }
    }

    protected function hasActiveColumn(): bool
    {
        $model = new $this->model;
        return Schema::hasColumn($model->getTable(), 'active');
    }

    protected function validateData(Request $request, $id = null)
    {
        return $request->all();
    }
}