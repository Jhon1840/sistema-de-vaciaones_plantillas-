import assert from 'node:assert/strict';
import test from 'node:test';
import { numberedPageWindow } from '../../resources/js/components/data-table/pagination.ts';

test('separates navigation links from numbered pages and keeps the ellipsis', () => {
    const page = (page) => ({ page, url: `?page=${page}`, active: page === 1 });
    const gap = { url: null, active: false };
    const window = [page(1), page(2), gap, page(20)];

    assert.deepEqual(numberedPageWindow([gap, ...window, page(2)]), window);
});
