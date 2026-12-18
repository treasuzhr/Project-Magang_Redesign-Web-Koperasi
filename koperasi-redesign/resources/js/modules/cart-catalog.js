const EMPTY_CATALOG = { products: [], html: '' };
const FRESH_FOR_MS = 15_000;

function catalogKey(ids) {
    return [...ids].sort((left, right) => left - right).join(',');
}

export function createCartCatalog(fetchProducts, now = Date.now) {
    let snapshot;
    let loading;

    return (ids, refresh = false) => {
        const key = catalogKey(ids);
        if (loading?.key === key) return loading.promise;

        loading?.controller.abort();
        loading = undefined;
        if (!key) return Promise.resolve(EMPTY_CATALOG);
        if (!refresh && snapshot?.key === key && now() - snapshot.time < FRESH_FOR_MS) {
            return Promise.resolve(snapshot.data);
        }

        const request = { key, controller: new AbortController() };
        loading = request;
        request.promise = fetchProducts(ids, request.controller.signal).then(data => {
            if (loading === request) {
                snapshot = { key: catalogKey(data.products.map(product => product.id)), time: now(), data };
            }
            return data;
        }).finally(() => {
            if (loading === request) loading = undefined;
        });
        return request.promise;
    };
}
