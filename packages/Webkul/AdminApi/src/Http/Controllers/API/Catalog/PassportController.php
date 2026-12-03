<?php

namespace Webkul\AdminApi\Http\Controllers\API\Catalog;

use Illuminate\Http\JsonResponse;
use Webkul\AdminApi\Http\Controllers\API\ApiController;
use Webkul\AdminApi\Http\Requests\Catalog\PublishPassportApiRequest;
use Webkul\AdminApi\Http\Requests\Catalog\RedactPassportApiRequest;
use Webkul\AdminApi\Http\Resources\PublicationResource;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\ProductPassport\DataTransferObjects\PassportPublishRefusal;
use Webkul\ProductPassport\Http\Controllers\PublicationController as PassportFeature;
use Webkul\ProductPassport\Services\PassportFeature as PassportChannelFeature;
use Webkul\ProductPassport\Services\PassportPublishGuard;
use Webkul\Publication\Exceptions\InvalidPublicationTransitionException;
use Webkul\Publication\Jobs\PublishPassportForProductChannelJob;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Services\Publisher;

class PassportController extends ApiController
{
    public function __construct(
        protected ProductRepository $productRepository,
    ) {}

    /**
     * List publications, newest first, optionally filtered by product sku or status.
     */
    public function index(): JsonResponse
    {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $publications = Publication::query()
            ->with(['product', 'channel'])
            ->when(request()->filled('sku'), function ($query): void {
                $query->whereHas('product', fn ($q) => $q->where('sku', request('sku')));
            })
            ->when(request()->filled('status'), fn ($query) => $query->where('status', request('status')))
            ->orderByDesc('id')
            ->paginate(min(100, max(1, (int) request()->input('limit', 10))));

        return PublicationResource::collection($publications)->response();
    }

    /**
     * All publications for a single product, identified by sku.
     */
    public function get(string $sku): JsonResponse
    {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $product = $this->productRepository->findByField('sku', $sku)->first();
        if (! $product) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.products.product-not-found', ['sku' => $sku]));
        }

        $publications = Publication::query()
            ->with(['product', 'channel'])
            ->where('product_id', $product->id)
            ->orderByDesc('id')
            ->get();

        return PublicationResource::collection($publications)->response();
    }

    /**
     * Queue passport publication for a product on the given channel/locales.
     */
    public function publish(
        PublishPassportApiRequest $request,
        string $sku,
        PassportPublishGuard $publishGuard,
        PassportChannelFeature $channelFeature,
    ): JsonResponse {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $product = $this->productRepository->findByField('sku', $sku)->first();
        if (! $product) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.products.product-not-found', ['sku' => $sku]));
        }

        $channel = ChannelProxy::modelClass()::findOrFail($request->integer('channel_id'));

        abort_unless(
            $channelFeature->enabledFor($channel),
            403,
            trans('passport::app.catalog.products.edit.passport.publishing-disabled'),
        );

        $localeIds = $request->collect('locale_ids')->map(fn (mixed $id): int => (int) $id)->values()->all();

        $refusal = $publishGuard->refusal($product, $channel, $localeIds);

        if ($refusal instanceof PassportPublishRefusal) {
            return response()->json(['success' => false, ...$refusal->toArray()], 422);
        }

        PublishPassportForProductChannelJob::dispatch(
            $product->id,
            $channel->id,
            'dpp',
            $localeIds,
            auth()->guard('api')->id(),
        );

        return $this->successResponse(trans('passport::app.publications.publish-queued'), 202);
    }

    /**
     * Withdraw a publication, making its passport unresolvable.
     */
    public function withdraw(int $id, Publisher $publisher): JsonResponse
    {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $publication = Publication::find($id);
        if (! $publication) {
            return $this->modelNotFoundResponse(trans('passport::app.publications.not-found', ['id' => $id]));
        }

        try {
            $publisher->withdraw($publication);

            return $this->successResponse(trans('passport::app.publications.withdrawn'));
        } catch (InvalidPublicationTransitionException) {
            return $this->validateErrorResponse(
                ['status' => [trans('passport::app.publications.withdraw-invalid')]],
                trans('passport::app.publications.withdraw-invalid')
            );
        }
    }

    /**
     * Return a withdrawn publication to Published.
     */
    public function reinstate(int $id, Publisher $publisher): JsonResponse
    {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $publication = Publication::find($id);
        if (! $publication) {
            return $this->modelNotFoundResponse(trans('passport::app.publications.not-found', ['id' => $id]));
        }

        try {
            $publisher->reinstate($publication);

            return $this->successResponse(trans('passport::app.publications.reinstated'));
        } catch (InvalidPublicationTransitionException) {
            return $this->validateErrorResponse(
                ['status' => [trans('passport::app.publications.reinstate-invalid')]],
                trans('passport::app.publications.reinstate-invalid')
            );
        }
    }

    /**
     * GDPR erasure: redact every current version and flip the publication to Redacted.
     */
    public function redact(RedactPassportApiRequest $request, int $id, Publisher $publisher): JsonResponse
    {
        abort_unless(PassportFeature::featureEnabled(), 404);

        $publication = Publication::find($id);
        if (! $publication) {
            return $this->modelNotFoundResponse(trans('passport::app.publications.not-found', ['id' => $id]));
        }

        try {
            $publisher->redactAll($publication, (int) auth()->guard('api')->id(), (string) $request->input('reason'));

            return $this->successResponse(trans('passport::app.publications.redacted'));
        } catch (InvalidPublicationTransitionException) {
            return $this->validateErrorResponse(
                ['status' => [trans('passport::app.publications.redact-invalid')]],
                trans('passport::app.publications.redact-invalid')
            );
        }
    }
}
