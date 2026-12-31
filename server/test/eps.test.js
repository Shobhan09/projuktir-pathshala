import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { createServer } from 'node:http';
import { after, beforeEach, test } from 'node:test';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* Tests of the online payment, with a small EPS of our own */
const HASH_KEY = 'hash key of the tests';
const payments = new Map(); // what our EPS knows: { transactionId: { Status, TotalAmount } }
let isDown = false;
let tokens = 0; // how many our EPS gave
const makeToken = (seconds) => `head.${Buffer.from(JSON.stringify({ exp: Date.now() / 1000 + seconds })).toString('base64url')}.sign`;
let lifetime = 60;
let lastToken = '';

const sign = (text) => createHmac('sha512', HASH_KEY).update(text).digest('base64');

const epsServer = createServer(async (request, response) => {
    let text = '';
    for await (const part of request) text += part;
    const body = text && JSON.parse(text);
    const { pathname, searchParams } = new URL(request.url, 'http://eps.test');
    const send = (status, answer) => response.writeHead(status).end(JSON.stringify(answer));

    if (isDown) return send(500, {});
    if (pathname === '/v1/Auth/GetToken') {
        const isRight = body.password === 'secret' && request.headers['x-hash'] === sign('shop');
        tokens += 1;
        lastToken = makeToken(lifetime);
        return send(200, { token: isRight ? lastToken : null, errorMessage: isRight ? null : 'wrong' });
    }
    const id = body?.merchantTransactionId ?? searchParams.get('merchantTransactionId');
    if (request.headers.authorization !== `Bearer ${lastToken}` || request.headers['x-hash'] !== sign(id)) return send(401, {});
    if (pathname === '/v1/EPSEngine/InitializeEPS') {
        // The real EPS says "Cancel" as long as nobody has paid
        payments.set(id, { Status: 'Cancel', TotalAmount: body.totalAmount.toFixed(2), returnUrl: body.successUrl, failUrl: body.failUrl });
        return send(200, { RedirectURL: `https://eps.test/PG?data=${id}`, ErrorMessage: '' });
    }
    return send(200, { MerchantTransactionId: id, ...payments.get(id) });
});
await new Promise((resolve) => epsServer.listen(0, '127.0.0.1', resolve));
after(() => epsServer.close());

Object.assign(process.env, {
    EPS_TEST_URL: `http://127.0.0.1:${epsServer.address().port}`,
    EPS_MERCHANT_ID: 'merchant',
    EPS_STORE_ID: 'store',
    EPS_USERNAME: 'shop',
    EPS_PASSWORD: 'secret',
    EPS_HASH_KEY: HASH_KEY,
    SITE_URL: 'http://website.test',
});
const { address, openBrowser } = await startServer('projuktir-pathshala-test-eps');
const { Order } = mongoose.models;
let students = 0;

beforeEach(() => (isDown = false));

async function openStudent() {
    const send = openBrowser();
    students += 1;
    const { status } = await send('POST', '/account/sign-up', {
        role: 'student',
        name: 'Test Student',
        email: `eps${students}@example.com`,
        phone: `01733662${String(students).padStart(3, '0')}`,
        password: 'test-password',
    });
    assert.equal(status, 201);
    return send;
}

/* Course 1 online costs 4990 */
const makeOrder = (changes) => ({
    name: 'Test Buyer',
    phone: '01733333333',
    method: 'eps',
    items: [{ courseId: 1, mode: 'online' }],
    total: 4990,
    ...changes,
});

async function startOrder(student) {
    const { status, data } = await student('POST', '/orders', makeOrder());
    assert.equal(status, 201);
    return { ...data, id: data.payUrl.split('data=')[1] };
}

/* EPS sends the browser back. Gives the page where the student arrives */
async function comeBack(id, query = '') {
    const response = await fetch(`${address}/api/orders/eps/${id}${query}`, { redirect: 'manual' });
    assert.equal(response.status, 303);
    return response.headers.get('location').replace('http://website.test', '');
}

const getOrders = async (student) => (await student('GET', '/orders')).data.orders;

test('a paid order is confirmed at once', async () => {
    const student = await openStudent();
    const { order, payUrl, id } = await startOrder(student);
    assert.equal(order.status, 'pending');
    assert.match(payUrl, /^https:\/\/eps\.test\/PG/);
    assert.equal(payments.get(id).returnUrl, `http://website.test/api/orders/eps/${id}`);

    payments.get(id).Status = 'Success';
    assert.equal(await comeBack(id), `/orders?new=${order.number}`);
    const [saved] = await getOrders(student);
    assert.equal(saved.status, 'confirmed');
    assert.ok(saved.payment.paidAt);
});

test('an address that says "Success" is not a payment', async () => {
    const student = await openStudent();
    const { id } = await startOrder(student);
    await comeBack(id, `?Status=Success&MerchantTransactionId=${id}`);
    assert.equal((await getOrders(student))[0].status, 'pending');

    payments.get(id).Status = 'Failed';
    assert.equal(await comeBack(id, '?Status=Success'), '/checkout?payment=failed');
    assert.deepEqual(await getOrders(student), []);
    assert.equal(await comeBack('nothing', '?Status=Success'), '/checkout?payment=failed');
});

test('another amount does not pay the order', async () => {
    const student = await openStudent();
    const { id } = await startOrder(student);
    Object.assign(payments.get(id), { Status: 'Success', TotalAmount: '1.00' });
    await comeBack(id);
    assert.equal((await getOrders(student))[0].status, 'pending');
    assert.equal((await student('POST', '/orders', makeOrder())).status, 409); // our team has to look at it
});

test('who goes back without paying can order again, and a late payment is not lost', async () => {
    const { checkOpenPayments } = await import('../src/utils/paymentOrders.js');
    const student = await openStudent();
    const { id } = await startOrder(student);
    assert.equal(payments.get(id).failUrl, `http://website.test/api/orders/eps/${id}/back`);
    assert.equal(await comeBack(`${id}/back`), '/checkout?payment=failed'); // the student is back, so it is over
    assert.deepEqual(await getOrders(student), []);
    await checkOpenPayments();
    assert.deepEqual(await getOrders(student), []);

    payments.get(id).Status = 'Success';
    await checkOpenPayments();
    const [saved] = await getOrders(student);
    assert.equal(saved.status, 'confirmed');
    assert.ok(saved.payment.paidAt);
});

test('who pays and closes the browser is found', async () => {
    const { checkOpenPayments } = await import('../src/utils/paymentOrders.js');
    const student = await openStudent();
    const { order, id } = await startOrder(student);
    const readStatus = async () => (await Order.findOne({ number: order.number })).status;
    await checkOpenPayments();
    assert.equal(await readStatus(), 'pending'); // perhaps the student is still paying

    payments.get(id).Status = 'Success';
    const lastAsked = new Map();
    await checkOpenPayments(lastAsked);
    assert.equal(await readStatus(), 'confirmed');

    // "Success" in the address of "back" is no harm
    assert.equal(await comeBack(`${id}/back`), `/orders?new=${order.number}`);
    assert.equal(await readStatus(), 'confirmed');
});

test('an order nobody pays waits for a day', async (context) => {
    const { checkOpenPayments } = await import('../src/utils/paymentOrders.js');
    const student = await openStudent();
    const { order } = await startOrder(student);
    const readStatus = async () => (await Order.findOne({ number: order.number })).status;
    await checkOpenPayments();
    assert.equal((await getOrders(student))[0].status, 'pending');
    assert.equal(await readStatus(), 'pending');

    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + 25 * 60 * 60 * 1000 }); // tomorrow
    await checkOpenPayments();
    context.mock.timers.reset();
    assert.equal(await readStatus(), 'cancelled');
});

test('the checkout has cash and EPS, also when older methods were saved', async () => {
    const { Section } = mongoose.models;
    const { getFirstContent } = await import('../src/content/sections.js');
    const readMethods = async () =>
        (await openBrowser()('GET', '/content')).data.sections.checkoutPage.paymentMethods.map(({ id }) => id);
    assert.deepEqual(await readMethods(), ['cash', 'bkash', 'eps']);

    const old = { ...getFirstContent('checkoutPage'), paymentMethods: [{ id: 'bkash' }] };
    await Section.create({ _id: 'checkoutPage', content: old });
    assert.deepEqual(await readMethods(), ['cash', 'bkash', 'eps']);
    await Section.deleteOne({ _id: 'checkoutPage' });
    const before = getFirstContent('checkoutPage').paymentMethods.filter(({ id }) => id !== 'bkash');
    await Section.create({ _id: 'checkoutPage', content: { ...getFirstContent('checkoutPage'), paymentMethods: before } });
    assert.deepEqual(await readMethods(), ['cash', 'bkash', 'eps']);
    await Section.deleteOne({ _id: 'checkoutPage' });
});

test('the checkout asks how the student can pay', async () => {
    const { data } = await (await openStudent())('GET', '/orders/methods');
    assert.deepEqual(data, { methods: ['cash', 'eps'], tests: ['eps'] });
    assert.equal((await openBrowser()('GET', '/orders/methods')).status, 401);
});

test('who left the page of EPS can try again', async () => {
    const student = await openStudent();
    const first = await startOrder(student);
    const second = await startOrder(student);
    assert.equal((await getOrders(student)).length, 1);

    // The first page was still open, and the student paid there
    payments.get(first.id).Status = 'Success';
    assert.equal(await comeBack(first.id), `/orders?new=${first.order.number}`);
    assert.equal((await student('POST', '/orders', makeOrder({ method: 'cash' }))).status, 409);
    assert.notEqual(first.id, second.id);
});

test('the money is found when the student did not come back', async () => {
    const student = await openStudent();
    const { id } = await startOrder(student);
    payments.get(id).Status = 'Success';
    assert.equal((await getOrders(student))[0].status, 'confirmed');
});

test('a paid order that an admin cancelled stays cancelled', async () => {
    const student = await openStudent();
    const { id } = await startOrder(student);
    payments.get(id).Status = 'Success';
    await comeBack(id);
    await Order.updateOne({ 'payment.transactionId': id }, { status: 'cancelled' });
    await comeBack(id);
    assert.equal((await getOrders(student))[0].status, 'cancelled');
});

test('questions of the same moment use one token, but never an old one', async (context) => {
    const { readPayment } = await import('../src/utils/eps.js');
    const { id } = await startOrder(await openStudent());
    const ask = () => readPayment({ mode: 'sandbox', transactionId: id, total: 4990 });
    const before = tokens;
    for (let i = 0; i < 5; i += 1) assert.deepEqual(await ask(), { answer: 'waiting' });
    assert.equal(tokens, before);

    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + 48 * 60 * 60 * 1000 });
    lifetime = 3; // almost over: only for one question
    await ask();
    await ask();
    lifetime = 60;
    assert.equal(tokens, before + 2);
    context.mock.timers.reset();
});

test('EPS does not answer', async () => {
    const student = await openStudent();
    const { id } = await startOrder(student);
    isDown = true;
    await comeBack(id);
    assert.equal((await getOrders(student))[0].status, 'pending');
    assert.equal((await student('POST', '/orders', makeOrder())).status, 409); // perhaps it was paid

    const other = await openStudent();
    assert.equal((await other('POST', '/orders', makeOrder())).status, 503);
    assert.deepEqual(await getOrders(other), []);
    assert.equal((await other('POST', '/orders', makeOrder({ method: 'cash' }))).status, 201);
});
