<?php

use App\Traits\MediaManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MediaManagerFixtureModel extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'media_manager_fixtures';

    protected $guarded = [];
}

class MediaManagerFixtureUser
{
    use MediaManager;
}

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    Schema::create('media_manager_fixtures', function (Blueprint $table) {
        $table->id();
        $table->timestamps();
    });

    $this->manager = new MediaManagerFixtureUser;
    $this->model = MediaManagerFixtureModel::create();
});

it('uploads multiple images with uuid file names', function () {
    $request = new Request;
    $request->files->set('images', [
        UploadedFile::fake()->image('a.jpg'),
        UploadedFile::fake()->image('b.png'),
    ]);

    $result = $this->manager->uploadImages($request, 'images', $this->model, 'user-image', 'public');

    expect($result)->toBeTrue();
    $media = $this->model->getMedia('user-image');
    expect($media)->toHaveCount(2);
    foreach ($media as $item) {
        expect(Str::isUuid(explode('.', $item->file_name)[0]))->toBeTrue();
    }
});

it('returns false from uploadImages when no file is present', function () {
    $request = new Request;

    expect($this->manager->uploadImages($request, 'images', $this->model, 'user-image', 'public'))->toBeFalse();
});

it('uploads a single image', function () {
    $request = new Request;
    $request->files->set('avatar', UploadedFile::fake()->image('avatar.jpg'));

    $result = $this->manager->uploadSingleImage($request, 'avatar', $this->model, 'user-image', 'public');

    expect($result)->toBeTrue();
    expect($this->model->getMedia('user-image'))->toHaveCount(1);
});

it('returns false from uploadSingleImage when no file is present', function () {
    $request = new Request;

    expect($this->manager->uploadSingleImage($request, 'avatar', $this->model, 'user-image', 'public'))->toBeFalse();
});

it('replaces existing media on updateSingleImage', function () {
    $request = new Request;
    $request->files->set('avatar', UploadedFile::fake()->image('first.jpg'));
    $this->manager->uploadSingleImage($request, 'avatar', $this->model, 'user-image', 'public');

    $request2 = new Request;
    $request2->files->set('avatar', UploadedFile::fake()->image('second.jpg'));
    $result = $this->manager->updateSingleImage($request2, 'avatar', $this->model, 'user-image', 'public');

    expect($result)->toBeTrue();
    expect($this->model->getMedia('user-image'))->toHaveCount(1);
});

it('returns false from updateSingleImage when no file is present', function () {
    $request = new Request;

    expect($this->manager->updateSingleImage($request, 'avatar', $this->model, 'user-image', 'public'))->toBeFalse();
});

it('clears the collection then uploads on updateImages', function () {
    $request = new Request;
    $request->files->set('images', [UploadedFile::fake()->image('one.jpg')]);
    $this->manager->uploadImages($request, 'images', $this->model, 'user-image', 'public');

    $request2 = new Request;
    $request2->files->set('images', [
        UploadedFile::fake()->image('two.jpg'),
        UploadedFile::fake()->image('three.jpg'),
    ]);
    $result = $this->manager->updateImages($request2, 'images', $this->model, 'user-image', 'public');

    expect($result)->toBeTrue();
    expect($this->model->getMedia('user-image'))->toHaveCount(2);
});

it('clears the collection on updateImages even when no file is present', function () {
    $request = new Request;
    $request->files->set('images', [UploadedFile::fake()->image('one.jpg')]);
    $this->manager->uploadImages($request, 'images', $this->model, 'user-image', 'public');

    $request2 = new Request;
    $result = $this->manager->updateImages($request2, 'images', $this->model, 'user-image', 'public');

    expect($result)->toBeFalse();
    expect($this->model->getMedia('user-image'))->toHaveCount(0);
});

it('deletes a media item by request id', function () {
    $request = new Request;
    $request->files->set('avatar', UploadedFile::fake()->image('avatar.jpg'));
    $this->manager->uploadSingleImage($request, 'avatar', $this->model, 'user-image', 'public');

    $mediaId = $this->model->getMedia('user-image')->first()->id;

    $deleteRequest = new Request;
    $deleteRequest->merge(['id' => $mediaId]);

    $result = $this->manager->deleteFile($deleteRequest, $this->model, 'user-image');

    expect($result)->toBeTrue();
    expect($this->model->refresh()->getMedia('user-image'))->toHaveCount(0);
});
