import assert from 'node:assert/strict';
import { test } from 'node:test';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* Tests of buying courses */
const { openBrowser } = await startServer('projuktir-pathshala-test-orders');
const { Offer, User } = mongoose.models;
const buyer = { name: 'Test Buyer', phone: '01733333333' };
let students = 0;

async function openStudent() {
    const send = openBrowser();
    students += 1;
    const { status } = await send('POST', '/account/sign-up', {
        role: 'student',
        name: 'Test Student',
        email: `student.nr${students}@gmail.com`,
        phone: `017112233${String(students).padStart(2, '0')}`,
        password: 'test-password',
    });
    assert.equal(status, 201);
    return send;
}

/* Course 1 online costs 4990 */
function makeOrder(changes) {
    return {
        ...buyer,
        method: 'cash',
        items: [{ courseId: 1, mode: 'online' }],
        total: 4990,
        ...changes,
    };
}

test('only a signed in student can buy', async () => {
    const visitor = openBrowser();
    assert.equal((await visitor('POST', '/orders', makeOrder())).status, 401);
    assert.equal((await visitor('GET', '/orders')).status, 401);
});

test('every way to learn has its own price', async () => {
    const student = await openStudent();
    const { status, data } = await student(
        'POST',
        '/orders',
        makeOrder({
            items: [
                { courseId: 1, mode: 'online' },
                { courseId: 10, mode: 'offline' }, // 1000 more than 2990
                { courseId: 3, mode: 'online' },
                { courseId: 14, mode: 'recorded' }, // always recorded: its own price
            ],
            total: 4990 + 3990 + 5990 + 1990,
        })
    );

    assert.equal(status, 201);
    assert.equal(data.order.status, 'pending');
    assert.deepEqual(data.order.payment, { method: 'cash' });
    assert.match(data.order.number, /^PP-\d{6}$/);
    assert.equal((await student('GET', '/orders')).data.orders.length, 1);
    assert.equal((await (await openStudent())('GET', '/orders')).data.orders.length, 0);
});

test('wrong orders are not saved', async () => {
    const student = await openStudent();
    const wrongItems = [
        undefined,
        [],
        [null],
        [{ courseId: 999, mode: 'online' }],
        [{ courseId: { $gt: 0 }, mode: 'online' }],
        [{ courseId: 14, mode: 'online' }], // only recorded
        [{ courseId: 1, mode: 'recorded' }], // only online and offline
        [{ courseId: 10, mode: 'recorded' }],
        [{ courseId: 1, mode: 'free' }],
        [
            { courseId: 1, mode: 'online' },
            { courseId: 1, mode: 'offline' },
        ],
    ];
    for (const items of wrongItems) {
        assert.equal((await student('POST', '/orders', makeOrder({ items }))).status, 400);
    }

    for (const method of ['rocket', '', undefined]) {
        const { data } = await student('POST', '/orders', makeOrder({ method }));
        assert.deepEqual(Object.keys(data.fields), ['method']);
    }

    assert.equal((await student('POST', '/orders', makeOrder({ total: 1 }))).status, 409);
    assert.equal((await student('GET', '/orders')).data.orders.length, 0);
});

test('a course can be bought once', async () => {
    const student = await openStudent();
    assert.equal((await student('POST', '/orders', makeOrder())).status, 201);
    const { status, data } = await student('POST', '/orders', makeOrder({ items: [{ courseId: 1, mode: 'offline' }], total: 5990 }));
    assert.equal(status, 409);
    assert.match(data.message.en, /^You have already ordered: \S/);
    assert.ok(!data.message.bn.includes('{titles}'));
});

test('two clicks at the same moment are one order', async () => {
    const student = await openStudent();
    const answers = await Promise.all([1, 2, 3].map(() => student('POST', '/orders', makeOrder())));
    assert.deepEqual(answers.map(({ status }) => status).sort(), [201, 409, 409]);
    assert.equal((await student('GET', '/orders')).data.orders.length, 1);
});

test('a course can be bought again after its modules or classes changed', async () => {
    const student = await openStudent();
    const { Course, Order } = mongoose.models;
    const buy = async () => (await student('POST', '/orders', makeOrder())).status;
    const change = (...lessons) =>
        Course.updateOne({ _id: 1 }, { $set: { details: { modules: [{ title: 'One', lessons }] } } });
    const confirm = (number) => Order.updateOne({ number }, { $set: { status: 'confirmed' } });

    await change('A', 'B');
    const { number } = (await student('POST', '/orders', makeOrder())).data.order;
    await change('A', 'B', 'C');
    assert.equal(await buy(), 409); // the first order is not paid yet

    await confirm(number);
    await change('B', 'A');
    assert.equal(await buy(), 409); // the same classes
    await change('A', 'B', 'C');
    assert.equal(await buy(), 201);
    assert.equal(await buy(), 409); // only once again

    // An order from before the versions: a change after the next try counts
    const old = await openStudent();
    const first = (await old('POST', '/orders', makeOrder())).data.order.number;
    await confirm(first);
    const { items } = await Order.findOne({ number: first }).lean();
    await Order.updateOne({ number: first }, { $set: { items: items.map(({ version, ...item }) => item) } });
    assert.equal((await old('POST', '/orders', makeOrder())).status, 409);
    await change('A');
    assert.equal((await old('POST', '/orders', makeOrder())).status, 201);
});

test('a coupon counts from the regular price, only while its offer runs', async () => {
    const student = await openStudent();
    const items = [
        { courseId: 1, mode: 'online' }, // 30% off 5500
        { courseId: 2, mode: 'offline' }, // 10% off 6500
        { courseId: 14, mode: 'recorded' }, // nothing
    ];
    const check = (code) => student('POST', '/orders/coupon', { code, items });

    await Offer.updateOne({ _id: 'winter' }, { everyYear: { start: '01-01', end: '12-31' } });
    assert.deepEqual((await check(' pp26 ')).data, { code: 'PP26', discount: 1140 + 140 });

    const withCoupon = makeOrder({ coupon: 'PP26' });
    assert.equal((await student('POST', '/orders', withCoupon)).status, 409); // 4990 is not right now
    const { data } = await student('POST', '/orders', { ...withCoupon, total: 3850 });
    assert.equal(data.order.discount, 1140);

    await Offer.updateOne({ _id: 'winter' }, { dates: [{ start: '2020-01-01', end: '2020-01-02' }] });
    for (const code of ['PP26', 'NOTHING', undefined, { $ne: 1 }]) {
        assert.equal((await check(code)).status, 400);
    }
});

test('a free course needs no payment', async () => {
    const student = await openStudent();
    const order = { ...buyer, items: [{ courseId: 7, mode: 'recorded' }], total: 0 };
    const { data } = await student('POST', '/orders', order);

    assert.equal(data.order.status, 'confirmed');
    assert.equal('payment' in data.order, false);
});

test('an admin confirms or cancels an order', async () => {
    const [admin, student] = [await openStudent(), await openStudent()];
    await User.updateOne({ email: `student.nr${students - 1}@gmail.com` }, { role: 'admin' });
    const order = makeOrder();
    const { number } = (await student('POST', '/orders', order)).data.order;

    assert.ok((await admin('GET', '/admin/summary')).data.pendingOrders > 0);
    const { items } = (await admin('GET', '/admin/orders?status=pending')).data;
    const path = `/admin/orders/${items.find((item) => item.number === number).id}`;

    assert.equal((await student('PUT', path, { status: 'confirmed' })).status, 403);
    assert.equal((await admin('PUT', path, { status: 'paid' })).status, 400);
    const { data } = await admin('PUT', path, { status: 'confirmed' });
    const ids = [...new Set(order.items.map(({ courseId }) => courseId))];
    assert.deepEqual([data.item.status, data.item.language, data.before, data.courses], ['confirmed', 'en', 'pending', ids]);
    assert.equal((await student('GET', '/orders')).data.orders[0].status, 'confirmed');

    // After "cancelled" the student can order the course again
    const cancelled = (await admin('PUT', path, { status: 'cancelled' })).data;
    assert.deepEqual([cancelled.before, cancelled.courses], ['confirmed', []]);
    assert.equal((await student('POST', '/orders', order)).status, 201);
});
