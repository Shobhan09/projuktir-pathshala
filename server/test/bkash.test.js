import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, beforeEach, test } from 'node:test';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* bKash as its guide says (version 2), with two small servers in the place of bKash and of the dashboard */
const KEY = 'only-for-the-tests-0123456789abcdef';
const account = { appKey: 'app', appSecret: 'app-secret', username: 'shop', password: 'secret' };
const settings = { isOn: true, mode: 'sandbox', testers: [], accounts: { sandbox: account, live: null } };
const dashboard = { bkash: settings, eps: { ...settings, isOn: false }, orders: [] };
const payments = new Map(); // what our bKash knows
const bkash = { grants: 0, executes: 0, losesAnswer: false };

async function listen(answer) {
    const server = createServer(async (request, response) => {
        let body = '';
        for await (const part of request) body += part;
        const [status, data] = answer(request, body && JSON.parse(body));
        response.writeHead(status).end(data === null ? 'no JSON' : JSON.stringify(data).replaceAll('\\n', '\n'));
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
process.env.EDUEX_URL = await listen(({ url }, body) => {
    if (url === '/api/site-content') return [200, content];
    if (url === '/api/site/payment-settings') return [200, { bkash: dashboard.bkash, eps: dashboard.eps }];
    if (url === '/api/site/orders') dashboard.orders.push(body);
    return [200, { status: 'active', address: null }];
});
process.env.BKASH_TEST_URL = await listen(({ url, headers }, body) => {
    const path = url.replace('/v2/tokenized-checkout', '');
    if (path === '/auth/grant-token') {
        bkash.grants += 1;
        const isRight = headers.username === 'shop' && headers.password === 'secret' && body.app_secret === 'app-secret';
        return [200, isRight ? { statusCode: '0000', id_token: 'token', expires_in: 3600 } : { statusCode: '9999', statusMessage: 'Invalid\n' }];
    }
    if (headers.authorization !== 'token' || headers['x-app-key'] !== 'app') return [401, { message: 'Unauthorized' }];
    if (path === '/payment/create') {
        assert.match(body.amount, /^\d+\.\d\d$/);
        const paymentId = `TR${payments.size + 1}`;
        payments.set(paymentId, { ...body, status: 'Initiated', isVerified: false });
        return [200, { paymentId, bkashURL: `https://bkash.test/?paymentId=${paymentId}`, transactionStatus: 'Initiated' }];
    }
    const payment = payments.get(body.paymentId);
    if (path === '/payment/execute') {
        bkash.executes += 1;
        if (!payment.isVerified) return [400, { externalCode: '2060', errorMessageEn: 'Payment execution pre-requisite' }];
        if (payment.status === 'Completed') return [400, { externalCode: '2062', errorMessageEn: 'Already completed' }];
        payment.status = 'Completed';
        return bkash.losesAnswer ? [502, null] : [200, { paymentId: body.paymentId, transactionStatus: 'Completed', trxId: 'DIK20PG0H4' }];
    }
    assert.equal(path, '/query/payment');
    return [200, { paymentId: body.paymentId, transactionStatus: payment.status, amount: payment.amount, currency: 'BDT',
        merchantInvoice: payment.merchantInvoiceNumber, ...(payment.status === 'Completed' && { trxId: 'DIK20PG0H4' }) }];
});
Object.assign(process.env, { DASHBOARD_KEY: KEY, SITE_URL: 'http://website.test' });
const { address, openBrowser } = await startServer('projuktir-pathshala-test-bkash');
const { Order, PaymentToken } = mongoose.models;
let students = 0;

beforeEach(() => Object.assign(bkash, { grants: 0, executes: 0, losesAnswer: false }));

async function openStudent() {
    const send = openBrowser();
    students += 1;
    const form = { role: 'student', name: 'Test Student', email: `bkash${students}@example.com`, phone: `0173366220${students}`, password: 'test-password' };
    assert.equal((await send('POST', '/account/sign-up', form)).status, 201);
    return send;
}

const form = { name: 'Test Buyer', phone: '01733333333', method: 'bkash', items: [{ courseId: 26, mode: 'online' }], total: 700 };

async function startOrder(student) {
    const { status, data } = await student('POST', '/orders', form);
    assert.equal(status, 201);
    const paymentId = data.payUrl.split('paymentId=')[1];
    return { number: data.order.number, paymentId, payment: payments.get(paymentId) };
}

/* bKash adds these to our address. Gives the page where the student arrives */
async function comeBack({ payment, paymentId }, status) {
    const path = new URL(payment.callbackURL).pathname;
    const response = await fetch(`${address}${path}?paymentID=${paymentId}&status=${status}&signature=x`, { redirect: 'manual' });
    assert.equal(response.status, 303);
    return response.headers.get('location').replace('http://website.test', '');
}

const read = (number) => Order.findOne({ number }).lean();

test('a student pays with bKash', async () => {
    const student = await openStudent();
    assert.deepEqual((await student('GET', '/orders/methods')).data, { methods: ['cash', 'bkash'], tests: ['bkash'] });
    const order = await startOrder(student);
    assert.equal(order.payment.amount, '700.00');
    assert.equal((await read(order.number)).status, 'pending');

    order.payment.isVerified = true;
    assert.equal(await comeBack(order, 'success'), `/orders?new=${order.number}`);
    const saved = await read(order.number);
    assert.equal(saved.status, 'confirmed');
    assert.equal(saved.payment.trxId, 'DIK20PG0H4');
    assert.ok(saved.payment.paidAt);

    // Loading the page again takes nothing twice
    assert.equal(await comeBack(order, 'success'), `/orders?new=${order.number}`);
    assert.equal(bkash.executes, 1);
    await new Promise((resolve) => setTimeout(resolve, 200));
    const notices = dashboard.orders.filter(({ number }) => number === order.number);
    assert.equal(notices.length, 1);
    assert.deepEqual([notices[0].method, notices[0].paid.payment.trxId, notices[0].paid.payment.mode], ['bkash', 'DIK20PG0H4', 'sandbox']);
});

test('"success" in the address is not a payment', async () => {
    const student = await openStudent();
    const order = await startOrder(student);
    await comeBack({ ...order, paymentId: 'TR999' }, 'success');
    assert.equal(bkash.executes, 0); // somebody else's guess changes nothing
    assert.equal((await read(order.number)).status, 'pending');

    assert.equal(await comeBack(order, 'success'), '/checkout?payment=failed'); // no PIN was typed
    assert.equal((await read(order.number)).status, 'cancelled');
});

test('no money is taken for an order that was cancelled', async () => {
    const student = await openStudent();
    const first = await startOrder(student);
    assert.equal(await comeBack(first, 'cancel'), '/checkout?payment=failed');
    const second = await startOrder(student);

    first.payment.isVerified = true; // the old page was still open
    assert.equal(await comeBack(first, 'success'), '/checkout?payment=failed');
    assert.equal(bkash.executes, 0);
    second.payment.isVerified = true;
    await comeBack(second, 'success');
    assert.equal((await read(second.number)).status, 'confirmed');
    assert.equal((await student('POST', '/orders', form)).status, 409);
});

test('the money is not lost when the answer of bKash is', async () => {
    const order = await startOrder(await openStudent());
    order.payment.isVerified = true;
    bkash.losesAnswer = true;
    assert.equal(await comeBack(order, 'success'), `/orders?new=${order.number}`);
    assert.equal((await read(order.number)).status, 'confirmed');
});

test('who pays and closes the browser is found, and an old order is left alone', async () => {
    const { checkOpenPayments } = await import('../src/utils/paymentOrders.js');
    const order = await startOrder(await openStudent());
    const { _id, ...old } = await read(order.number);
    await Order.create({ ...old, number: 'PP-1', payment: { method: 'bkash', sender: '01700000000', transactionId: 'OLD1' } });
    await checkOpenPayments();
    assert.equal((await read(order.number)).status, 'pending'); // perhaps the student is still paying
    order.payment.status = 'Completed'; // the server stopped before the answer came
    await checkOpenPayments();
    assert.equal((await read(order.number)).status, 'confirmed');
    assert.equal((await read('PP-1')).status, 'pending');
});

test('another amount does not pay the order', async () => {
    const order = await startOrder(await openStudent());
    Object.assign(order.payment, { isVerified: true, amount: '1.00' });
    await comeBack(order, 'success');
    assert.equal((await read(order.number)).status, 'pending'); // our team has to look at it
});

test('bKash allows two sign ins in an hour', async (context) => {
    await PaymentToken.deleteMany({});
    const student = await openStudent();
    await startOrder(student);
    await startOrder(student);
    assert.equal(bkash.grants, 1);
    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + 51 * 60 * 1000 });
    await startOrder(student);
    context.mock.timers.reset();
    assert.equal(bkash.grants, 2);
});

test('the dashboard checks an account', async () => {
    await PaymentToken.deleteMany({});
    const check = async (body, key = KEY) => {
        const response = await fetch(`${address}/api/admin/payments/bkash/check`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Dashboard-Key': key },
            body: JSON.stringify(body),
        });
        return [response.status, await response.json()];
    };
    assert.deepEqual(await check({ mode: 'sandbox', ...account }), [200, { problem: null }]);
    const wrong = { mode: 'sandbox', ...account, password: 'other' };
    for (let i = 0; i < 3; i += 1) assert.deepEqual(await check(wrong), [200, { problem: '9999 Invalid' }]);
    assert.equal(bkash.grants, 2); // the wrong one was asked once
    assert.equal((await check(wrong, 'x'))[0], 401);
});

test('off in the dashboard is off on the website', async (context) => {
    const student = await openStudent();
    dashboard.bkash = { ...settings, isOn: false };
    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + 2 * 60 * 60 * 1000 });
    assert.deepEqual((await student('GET', '/orders/methods')).data, { methods: ['cash'], tests: [] });
    assert.equal((await student('POST', '/orders', form)).status, 503);
    context.mock.timers.reset();
});
