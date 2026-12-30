import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, test } from 'node:test';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* The admin turns EPS on and off and changes between sandbox and live in the dashboard. Two small servers answer in
   the place of the dashboard and of EPS */
const KEY = 'only-for-the-tests-0123456789abcdef';
const account = (name) => ({ merchantId: name, storeId: 'store', username: name, password: 'secret', hashKey: 'hash' });
const start = { isOn: true, mode: 'sandbox', testers: [], accounts: { sandbox: account('demo'), live: account('shop') } };
let eps = start;
let isDown = false;
const used = []; // which account paid: "demo" or "shop"

async function listen(answer) {
    const server = createServer(async (request, response) => {
        let body = '';
        for await (const part of request) body += part;
        const [status, data] = answer(request, body && JSON.parse(body));
        response.writeHead(status).end(JSON.stringify(data));
    }).listen(0, '127.0.0.1');
    await new Promise((resolve) => server.once('listening', resolve));
    after(() => server.close());
    return `http://127.0.0.1:${server.address().port}`;
}

const content = {
    courseCategories: [{ id: 'design', icon: 'fa-solid fa-pen', name: { bn: 'D', en: 'D' } }],
    blogCategories: [],
    courses: [{ id: 26, title: 'Logo Design', category: 'design', type: 'live', price: 700, oldPrice: 900 }],
    mentors: [{ id: 'm', name: { bn: 'M', en: 'M' } }],
    posts: [{ id: 'p', category: 'x', author: 'm', courseId: 26 }],
};
process.env.EDUEX_URL = await listen(({ url, headers }) => {
    if (url === '/api/site-content') return [200, content];
    if (url !== '/api/site/payment-settings') return [200, { status: 'active', address: null }];
    if (isDown) return [500, {}];
    return headers['x-dashboard-key'] === KEY ? [200, { eps }] : [401, {}];
});
process.env.EPS_TEST_URL = await listen(({ url, headers }, body) => {
    if (url.endsWith('GetToken')) return [200, { token: body.userName }];
    const name = headers.authorization.replace('Bearer ', '');
    used.push(name);
    if (url.endsWith('InitializeEPS')) return [200, { RedirectURL: `https://eps.test/?data=${body.merchantTransactionId}` }];
    return [200, { Status: 'Success', MerchantTransactionId: new URL(url, 'http://eps.test').searchParams.get('merchantTransactionId'), TotalAmount: '700.00' }];
});
// .env does not count when there is a dashboard
Object.assign(process.env, { DASHBOARD_KEY: KEY, EPS_MODE: 'live', EPS_MERCHANT_ID: 'x', EPS_STORE_ID: 'x', EPS_USERNAME: 'x', EPS_PASSWORD: 'x', EPS_HASH_KEY: 'x' });
const { openBrowser } = await startServer('projuktir-pathshala-test-eps-settings');
const { config } = await import('../src/config/env.js');
const { Order } = mongoose.models;
let students = 0;

async function openStudent() {
    const send = openBrowser();
    const email = `settings${(students += 1)}@example.com`;
    const form = { role: 'student', name: 'Test Student', email, phone: `0173366210${students}`, password: 'test-password' };
    assert.equal((await send('POST', '/account/sign-up', form)).status, 201);
    return { send, email };
}

const order = { name: 'Test Buyer', phone: '01733333333', method: 'eps', items: [{ courseId: 26, mode: 'online' }], total: 700 };

/* The settings are kept for 5 seconds, so every change here is one that comes later */
async function change(context, changes) {
    eps = { ...start, ...changes };
    context.mock.timers.reset();
    later += 6000;
    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + later });
}
let later = 0;

test('the admin decides how the students pay', async (context) => {
    const { send } = await openStudent();
    const read = async () => (await send('GET', '/orders/methods')).data;

    assert.deepEqual(await read(), { methods: ['cash', 'eps'], isTest: true });
    await change(context, { mode: 'live' });
    assert.deepEqual(await read(), { methods: ['cash', 'eps'], isTest: false });
    await change(context, { isOn: false });
    assert.deepEqual(await read(), { methods: ['cash'], isTest: false });
    assert.equal((await send('POST', '/orders', order)).status, 503);
    await change(context, { mode: 'live', accounts: { sandbox: account('demo'), live: null } });
    assert.deepEqual(await read(), { methods: ['cash'], isTest: false });
});

test('an order keeps the account it was made with', async (context) => {
    await change(context, {});
    const { send } = await openStudent();
    const { status, data } = await send('POST', '/orders', order);
    assert.equal(status, 201);
    assert.equal(used.at(-1), 'demo');

    await change(context, { mode: 'live' });
    const [saved] = (await send('GET', '/orders')).data.orders; // asks EPS
    assert.equal(used.at(-1), 'demo');
    assert.equal(saved.status, 'confirmed');
    assert.equal(saved.payment.mode, 'sandbox');
    assert.equal((await Order.findOne({ number: data.order.number })).payment.mode, 'sandbox');

    const other = await openStudent();
    await other.send('POST', '/orders', order);
    assert.equal(used.at(-1), 'shop');
});

test('on the real website only the testers have the sandbox', async (context) => {
    config.isOnline = true;
    context.after(() => (config.isOnline = false));
    const [tester, other] = [await openStudent(), await openStudent()];
    await change(context, { testers: [tester.email] });

    assert.deepEqual((await tester.send('GET', '/orders/methods')).data, { methods: ['cash', 'eps'], isTest: true });
    assert.deepEqual((await other.send('GET', '/orders/methods')).data, { methods: ['cash'], isTest: false });
    assert.equal((await other.send('POST', '/orders', order)).status, 503);
    assert.equal((await tester.send('POST', '/orders', order)).status, 201);
});

test('the last settings stay when the dashboard does not answer', async (context) => {
    await change(context, { mode: 'live' });
    const { send } = await openStudent();
    await send('GET', '/orders/methods');
    isDown = true;
    await change(context, { isOn: false });
    assert.deepEqual((await send('GET', '/orders/methods')).data, { methods: ['cash', 'eps'], isTest: false });
    isDown = false;
});
