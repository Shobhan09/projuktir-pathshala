import { useState } from 'react';
import { saveItem, useBrowserState } from '../context/BrowserContext';
import { useSearchParams } from '../router/router';
import { filterCourses, sortCourses } from '../utils/courseFilters';

const COURSES_AT_ONCE = 9;
const COURSES_PER_CLICK = 6;

const VIEW_KEY = 'pp-view'; // the visitor's choice stays in the browser

const GROUPS = ['batch', 'recorded']; // see getGroup in utils/courses.js

const NO_FILTERS = {
    group: 'batch', // the part of the page
    query: '', // typed text
    categories: [], // ids, for example ['web', 'design']
    types: [], // ids, for example ['live']
    price: 'all', // 'all', 'paid' or 'free'
    rating: 0, // lowest rating
};

/* The address can already hold filters: /courses?q=seo, ?cat=web, ?type=live or ?type=free */
function readAddress(params) {
    const category = params.get('cat');
    const type = params.get('type');

    const filters = {
        ...NO_FILTERS,
        query: params.get('q') || '',
        categories: category ? [category] : [],
    };

    if (type === 'video' || type === 'free') {
        return { ...filters, group: 'recorded', price: type === 'free' ? 'free' : 'all' };
    }
    if (type) return { ...filters, types: [type] };

    // The part that has what the visitor looks for
    const group = GROUPS.find((id) => countFound(filters, id) > 0) ?? NO_FILTERS.group;
    return { ...filters, group };
}

/* The same filters in the other part. It has other types, and only recorded courses are free */
function moveTo(filters, group) {
    if (filters.group === group) return filters;
    return { ...filters, group, types: [], price: 'all' };
}

function countFound(filters, group) {
    return filterCourses(moveTo(filters, group)).length;
}

/* Everything the all courses page needs: the chosen filters and the courses that fit */
export function useCourseFilters() {
    const [params] = useSearchParams();
    const [filters, setFilters] = useState(() => readAddress(params));
    const [sort, setSort] = useState('popular');
    const [view, setView] = useBrowserState((storage) => storage.getItem(VIEW_KEY) || 'grid'); // or 'list'
    const [visibleCount, setVisibleCount] = useState(COURSES_AT_ONCE);

    const foundCourses = sortCourses(filterCourses(filters), sort);

    /* changeFilters({ price: 'free' }) changes one filter, the others stay */
    function changeFilters(changes) {
        setFilters({ ...filters, ...changes });
        setVisibleCount(COURSES_AT_ONCE);
    }

    /* toggleInFilter('categories', 'web') adds "web", or removes it when it is already there */
    function toggleInFilter(name, id) {
        const list = filters[name];
        const newList = list.includes(id) ? list.filter((item) => item !== id) : [...list, id];
        changeFilters({ [name]: newList });
    }

    function changeSort(newSort) {
        setSort(newSort);
        setVisibleCount(COURSES_AT_ONCE);
    }

    function changeView(newView) {
        setView(newView);
        saveItem(VIEW_KEY, newView);
    }

    return {
        filters,
        changeFilters,
        toggleInFilter,
        resetFilters: () => changeFilters({ ...NO_FILTERS, group: filters.group }),
        chooseGroup: (group) => changeFilters(moveTo(filters, group)),
        countInGroup: (group) => countFound(filters, group),
        sort,
        changeSort,
        view,
        changeView,
        foundCount: foundCourses.length,
        visibleCourses: foundCourses.slice(0, visibleCount),
        hasMore: foundCourses.length > visibleCount,
        showMore: () => setVisibleCount(visibleCount + COURSES_PER_CLICK),
    };
}
