import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { createServer } from 'node:http';
import { after, test } from 'node:test';
import { startServer } from './helpers/startServer.js';

/* A form with files goes straight to the dashboard. This small server answers in its place */
const got = [];
let isWorking = true;
const dashboard = createServer(async (request, response) => {
    if (!isWorking) return request.socket.destroy();
    let size = 0;
    for await (const chunk of request) size += chunk.length;
    got.push({ method: request.method, url: request.url, headers: request.headers, size });
    response.writeHead(422, {
        'Content-Type': 'application/json',
        'Set-Cookie': ['a=1; Path=/', 'b=2; Path=/'],
    });
    response.end('{"message":"Course title is required."}');
});
await new Promise((resolve) => dashboard.listen(0, '127.0.0.1', resolve));
after(() => dashboard.close());

process.env.EDUEX_URL = `http://127.0.0.1:${dashboard.address().port}`;
const { address } = await startServer('projuktir_test_forms');
const { setWebsite } = await import('../src/app.js');
setWebsite((request, response) => response.end('the website'));
after(() => setWebsite(null));

function send(path, megabytes) {
    const form = new FormData();
    form.append('featured_image', new Blob([randomBytes(megabytes * 1024 * 1024)]), 'a.png');
    return fetch(address + path, { method: 'POST', body: form, headers: { Cookie: 'session=x' } });
}

test('a big form reaches the dashboard whole, with its answer and cookies', async () => {
    const response = await send('/instructor/courses/38?a=b', 25);
    assert.equal(response.status, 422);
    assert.deepEqual(await response.json(), { message: 'Course title is required.' });
    assert.deepEqual(response.headers.getSetCookie(), ['a=1; Path=/', 'b=2; Path=/']);

    const { method, url, headers, size } = got.pop();
    assert.deepEqual([method, url, headers.cookie], ['POST', '/instructor/courses/38?a=b', 'session=x']);
    assert.equal(headers['x-forwarded-host'], new URL(address).host);
    assert.equal(size, Number(headers['content-length']));
    assert.ok(size > 25 * 1024 * 1024);
});

test('the API of the dashboard gets files too, our own API and pages do not go there', async () => {
    await send('/api/v1/courses', 1);
    assert.equal(got.pop().url, '/api/v1/courses');

    assert.notEqual((await send('/api/admin/uploads', 1)).status, 422);
    assert.equal(await (await fetch(`${address}/instructor/courses`)).text(), 'the website');
    assert.equal(got.length, 0);
});

test('without an answer of the dashboard the teacher gets a message', async () => {
    isWorking = false;
    const response = await send('/instructor/courses/38', 1);
    isWorking = true;
    assert.equal(response.status, 502);
    assert.match((await response.json()).message, /could not be sent/);
});
