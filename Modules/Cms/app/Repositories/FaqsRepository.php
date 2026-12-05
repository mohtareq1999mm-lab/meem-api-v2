<?php

namespace Modules\Cms\Repositories;

use App\Repositories\Repository;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Cms\Models\Faqs;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\FaqsRepository
// (legacy packages/marvel/src/Database/Repositories/FaqsRepository.php lines 14-89).
// Deviation S1: Prettus base and RequestCriteria replaced by the thin Repository (ADR 0024);
// the `search` and `orderBy` request criteria are pinned explicitly in paginate() below.
class FaqsRepository extends Repository
{
    /**
     * Legacy $fieldSearchable (field => operator).
     *
     * @var array<string, string>
     */
    protected array $fieldSearchable = [
        'faq_title' => 'like',
    ];

    /**
     * @var array<int, string>
     */
    protected array $dataArray = [
        'faq_title',
        'faq_description',
        'status',
    ];

    public function model(): string
    {
        return Faqs::class;
    }

    /**
     * Index query: the controller's whitelisted order, plus the two request criteria the
     * Prettus RequestCriteria applied implicitly (`search`, `orderBy`/`sortedBy`).
     */
    public function paginate(Request $request, int|string $limit, ?string $order, string $sortedBy): LengthAwarePaginator
    {
        $query = $this->newQuery();

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $term = str_contains($search, ':') ? explode(':', $search, 2)[1] : $search;
            $query->where(function ($q) use ($term) {
                foreach (array_keys($this->fieldSearchable) as $field) {
                    $q->orWhere($field, 'like', "%{$term}%");
                }
            });
        }

        if ($order && in_array($order, ['id', 'faq_title', 'faq_description', 'status', 'created_at', 'updated_at'])) {
            $query->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }

        return $query->paginate($limit)->withQueryString();
    }

    public function storeFaqs(Request $request): Faqs
    {
        try {
            $data = $request->only($this->dataArray);

            return Faqs::query()->create($data);
        } catch (Exception $th) {
            throw new Exception(SOMETHING_WENT_WRONG, 500);
        }
    }

    public function updateFaqs(Request $request, Faqs $faqs): Faqs
    {
        try {
            $faqs->update($request->only($this->dataArray));

            return $faqs;
        } catch (Exception $e) {
            throw new Exception(SOMETHING_WENT_WRONG, 500);
        }
    }

    /**
     * @param  array<int, int|string>  $faqs
     */
    public function reorder(array $faqs): void
    {
        try {
            Faqs::setNewOrder($faqs);
        } catch (Exception $e) {
            throw new HttpException(500, $e->getMessage());
        }
    }
}
