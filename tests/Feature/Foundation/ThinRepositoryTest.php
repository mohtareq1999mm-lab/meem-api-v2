<?php

use App\Repositories\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

class ThinRepositoryFixtureModel extends Model
{
    use SoftDeletes;

    protected $table = 'thin_repository_fixtures';

    protected $guarded = [];
}

class ThinRepositoryFixture extends Repository
{
    public function model(): string
    {
        return ThinRepositoryFixtureModel::class;
    }
}

uses(RefreshDatabase::class);

beforeEach(function () {
    Schema::create('thin_repository_fixtures', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->softDeletes();
        $table->timestamps();
    });

    $this->repository = new ThinRepositoryFixture;
});

it('finds a model by id and returns null when missing', function () {
    $model = ThinRepositoryFixtureModel::create(['name' => 'A', 'email' => 'a@x.com']);

    expect($this->repository->find($model->id)->id)->toBe($model->id);
    expect($this->repository->find(999))->toBeNull();
});

it('findOrFail returns the model or throws ModelNotFoundException', function () {
    $model = ThinRepositoryFixtureModel::create(['name' => 'A', 'email' => 'a@x.com']);

    expect($this->repository->findOrFail($model->id)->id)->toBe($model->id);
    $this->repository->findOrFail(999);
})->throws(ModelNotFoundException::class);

it('creates a model through the repository', function () {
    $model = $this->repository->create(['name' => 'B', 'email' => 'b@x.com']);

    expect($model->exists)->toBeTrue();
    expect(ThinRepositoryFixtureModel::where('email', 'b@x.com')->exists())->toBeTrue();
});

it('finds one by field', function () {
    ThinRepositoryFixtureModel::create(['name' => 'C', 'email' => 'c@x.com']);

    expect($this->repository->findOneByField('email', 'c@x.com')->name)->toBe('C');
    expect($this->repository->findOneByField('email', 'missing@x.com'))->toBeNull();
});

it('finds one where', function () {
    ThinRepositoryFixtureModel::create(['name' => 'D', 'email' => 'd@x.com']);

    expect($this->repository->findOneWhere(['name' => 'D'])->email)->toBe('d@x.com');
});

it('supports the legacy index() builder flow: with, where, orderBy, paginate, withQueryString', function () {
    ThinRepositoryFixtureModel::create(['name' => 'Zed', 'email' => 'z@x.com']);
    ThinRepositoryFixtureModel::create(['name' => 'Amy', 'email' => 'a@x.com']);

    $query = $this->repository->with([]);
    $query->where('name', 'LIKE', '%m%');
    $query->orderBy('name', 'asc');
    $page = $query->paginate(15)->withQueryString();

    expect($page->total())->toBe(1);
    expect($page->items()[0]->name)->toBe('Amy');
});

it('supports onlyTrashed on the builder from with()', function () {
    $kept = ThinRepositoryFixtureModel::create(['name' => 'Keep', 'email' => 'k@x.com']);
    $trashed = ThinRepositoryFixtureModel::create(['name' => 'Trash', 'email' => 't@x.com']);
    $trashed->delete();

    $page = $this->repository->with([])->onlyTrashed()->paginate(15);

    expect($page->total())->toBe(1);
    expect($page->items()[0]->id)->toBe($trashed->id);
});
