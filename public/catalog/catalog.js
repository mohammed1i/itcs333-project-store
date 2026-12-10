
'use strict';

const category = document.getElementById('category');
const search = document.getElementById('search');
const results = document.getElementById('catalog-products');
const statusText = document.getElementById('status');
const details = document.getElementById('details');

let listRequest = 0;
let detailRequest = 0;

async function catalogRequest(path) {
    try {
        const response = await apiFetch(path);

        if (!response) {
            return null;
        }

        if (!response.ok) {
            showBanner(
                response.status === 404
                    ? 'Product not found.'
                    : 'Unable to load catalog data.'
            );

            return null;
        }

        return await response.json();

    } catch (error) {
        showBanner('Unable to read catalog data.');
        return null;
    }
}

async function loadCategories() {

    const body = await catalogRequest('/api/catalog/categories');

    if (!body || !Array.isArray(body.data)) {
        return;
    }

    for (const item of body.data) {

        const option = document.createElement('option');

        option.value = item.id;
        option.textContent = item.name;

        category.appendChild(option);
    }
}

async function loadCatalog() {

    const request = ++listRequest;

    ++detailRequest;

    details.hidden = true;
    results.replaceChildren();

    statusText.textContent = 'Loading products...';

    const params = new URLSearchParams();

    if (category.value) {
        params.set('category_id', category.value);
    }

    if (search.value.trim()) {
        params.set('q', search.value.trim());
    }

    const body = await catalogRequest(
        '/api/catalog/products?' + params.toString()
    );

    if (request !== listRequest) {
        return;
    }

    if (!body || !Array.isArray(body.data)) {
        statusText.textContent = 'Products unavailable.';
        return;
    }

    statusText.textContent =
        body.data.length + ' product(s) found.';

    for (const product of body.data) {

        const card = document.createElement('article');
        card.className = 'card';

        const title = document.createElement('h3');
        title.textContent = product.name;

        const price = document.createElement('p');
        price.textContent =
            '$' + Number(product.price).toFixed(2);

        const stock = document.createElement('p');
        stock.textContent = product.stock + ' in stock';

        const button = document.createElement('button');
        button.textContent = 'View details';

        button.addEventListener('click', () => {
            viewProduct(product.id);
        });

        card.append(title, price, stock, button);
        results.appendChild(card);
    }
}

async function viewProduct(id) {

    const request = ++detailRequest;

    hideBanner();
    details.hidden = true;

    const product = await catalogRequest(
        '/api/catalog/products/' + encodeURIComponent(id)
    );

    if (!product || request !== detailRequest) {
        return;
    }

    details.replaceChildren();

    const title = document.createElement('h3');
    title.textContent = product.name;

    const info = document.createElement('p');

    const option = Array.from(category.options).find(
        o => o.value === String(product.category_id)
    );

    info.textContent =
        'Price: $' + Number(product.price).toFixed(2) +
        ' | Stock: ' + product.stock +
        ' | Category: ' +
        (option ? option.textContent : product.category_id);

    const close = document.createElement('button');
    close.textContent = 'Close details';

    close.addEventListener('click', () => {
        details.hidden = true;
    });

    details.append(title, info, close);

    details.hidden = false;

    details.scrollIntoView({ block: 'nearest' });
}

document.getElementById('filters').addEventListener(
    'submit',
    event => {
        event.preventDefault();
        hideBanner();
        loadCatalog();
    }
);

category.addEventListener('change', () => {
    hideBanner();
    loadCatalog();
});

document.getElementById('filters').addEventListener(
    'reset',
    () => {
        setTimeout(() => {
            hideBanner();
            loadCatalog();
        }, 0);
    }
);

loadCategories();
loadCatalog();
