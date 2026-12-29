import { batches, categoryDetails, courseCategories, courseTypes } from '../content/sections';
import { courses, whenFilled } from '../content/siteData';

export function findCourse(id) {
    return courses.find((course) => course.id === id);
}

export function findCategory(id) {
    return courseCategories.find((category) => category.id === id);
}

export function findType(id) {
    return courseTypes.find((type) => type.id === id);
}

/* What the course teaches: { description, learn, tools, modules, jobs }.
   What the course does not have itself comes from its category. */
export function getCourseDetails(course) {
    const details = categoryDetails.find((item) => item.id === course.category);
    return { ...details, ...course.details };
}

export function courseLink(course) {
    return `/courses/${course.id}`;
}

/* All courses of a category */
export function categoryLink(category) {
    return `/courses?cat=${category.id}`;
}

/* The two parts of the all courses page: "batch" (online and offline) and "recorded" (videos and free) */
export function getGroup(course) {
    return isSelfPaced(course) ? 'recorded' : 'batch';
}

/* countCourses('batch', 'category', 'web') or countCourses('batch', 'type', 'live') */
export function countCourses(group, field, id) {
    return courses.filter((course) => getGroup(course) === group && course[field] === id).length;
}

/* Discount in percent, 0 when there is none */
export function getDiscount(course) {
    if (course.price === 0 || course.oldPrice <= course.price) {
        return 0;
    }
    return Math.round((1 - course.price / course.oldPrice) * 100);
}

/* Recorded and free courses have no batches: they start at any time */
export function isSelfPaced(course) {
    return course.type === 'video' || course.type === 'free';
}

/* The ways to learn: { id, name, start } */
const modes = [];
whenFilled(() => {
    modes.splice(
        0,
        modes.length,
        ...batches.list.map(({ id, name, startDate }) => ({ id, name, start: startDate })),
        { id: 'recorded', name: batches.recorded.name, start: batches.selfPaced.start }
    );
});

export function findMode(id) {
    return modes.find((mode) => mode.id === id);
}

/* Online and offline, or only recorded for a course without batches */
export function getModes(course) {
    return isSelfPaced(course) ? [findMode('recorded')] : modes.filter(({ id }) => id !== 'recorded');
}

/* The price in this mode. The server counts the same (server/src/utils/prices.js) */
export function getPrices(course, mode) {
    const { price, oldPrice } = course;

    if (isSelfPaced(course)) return { price, oldPrice };

    const { extraPrice } = batches.list.find(({ id }) => id === mode);
    return { price: price + extraPrice, oldPrice: oldPrice + extraPrice };
}

/* The batches that still have seats, the newest course first: [{ course, batch, price }] */
export function getOpenBatches() {
    return courses
        .filter((course) => !isSelfPaced(course))
        .sort((a, b) => (b.addedOrder ?? 0) - (a.addedOrder ?? 0))
        .flatMap((course) =>
            batches.list
                .filter(({ seatsLeft }) => seatsLeft > 0)
                .map((batch) => ({ course, batch, price: getPrices(course, batch.id).price }))
        );
}

/* Three more courses: first from the same category, then the most popular ones */
export function getRelatedCourses(course) {
    const others = courses.filter((item) => item.id !== course.id);
    const sameCategory = others.filter((item) => item.category === course.category);
    const popular = others
        .filter((item) => item.category !== course.category)
        .sort((a, b) => b.students - a.students);

    return [...sameCategory, ...popular].slice(0, 3);
}

/* The paid courses with the most students */
export function getPopularCourses(count) {
    return courses
        .filter((course) => course.price > 0)
        .sort((a, b) => b.students - a.students)
        .slice(0, count);
}

/* How many percent gave five, four, three, two and one star.
   Calculated from the average until there are real reviews. */
export function getRatingShares(course) {
    const five = Math.min(95, Math.round((course.rating - 4) * 85));
    return [five, Math.max(0, 94 - five), 4, 1, 1];
}
