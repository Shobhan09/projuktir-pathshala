'use client';

import { useState } from 'react';
import { useLocation } from '../router/router';
import { useLanguage } from '../context/LanguageContext';
import { coursesPage } from '../content/sections';
import { courses } from '../content/siteData';
import { countCourses, getGroup } from '../utils/courses';
import { useCourseFilters } from '../hooks/useCourseFilters';
import { getDescription, isShown } from '../utils/places';
import { usePageTitle } from '../hooks/usePageTitle';
import Section from '../components/Section/Section';
import Container from '../components/Container/Container';
import CategoryStrip from '../components/CategoryStrip/CategoryStrip';
import PageTitle from '../components/PageTitle/PageTitle';
import SearchBox from '../components/SearchBox/SearchBox';
import CourseGroups from '../sections/courses/CourseGroups/CourseGroups';
import CourseFilters from '../sections/courses/CourseFilters/CourseFilters';
import CourseToolbar from '../sections/courses/CourseToolbar/CourseToolbar';
import ActiveFilters from '../sections/courses/ActiveFilters/ActiveFilters';
import CourseResults from '../sections/courses/CourseResults/CourseResults';
import Partners from '../sections/shared/Partners/Partners';
import SisterConcerns from '../sections/shared/SisterConcerns/SisterConcerns';
import PaymentMethods from '../sections/shared/PaymentMethods/PaymentMethods';
import './CoursesPage.css';

export default function CoursesPage() {
    const location = useLocation();
    usePageTitle(coursesPage.pageTitle, getDescription('courses'));

    return (
        <>
            {/* The key starts the search again with fresh filters
                when a link such as /courses?type=live is opened */}
            <CourseBrowser key={location.key} />

            {isShown('courses.partners') && <Partners background="white" />}
            {isShown('courses.sisterConcerns') && <SisterConcerns background="light" />}
            {isShown('courses.paymentMethods') && <PaymentMethods background="white" />}
        </>
    );
}

/* The search, the filters and the list work together,
   so they share the same "browser" (see hooks/useCourseFilters.js). */
function CourseBrowser() {
    const { t } = useLanguage();
    const browser = useCourseFilters();
    const { categories, group } = browser.filters;
    const [isPanelOpen, setIsPanelOpen] = useState(false); // filters on tablets and phones

    function scrollToCourses() {
        document.getElementById('course-browser').scrollIntoView({ behavior: 'smooth' });
    }

    return (
        <Section background="light" className="courses-page">
            <Container>
                <PageTitle title={t(coursesPage.title)} highlight={t(coursesPage.titleHighlight)} />

                {/* The courses below change while typing */}
                <div className="courses-search">
                    <SearchBox
                        placeholder={t(coursesPage.searchPlaceholder)}
                        buttonText={t(coursesPage.searchButton)}
                        query={browser.filters.query}
                        onQueryChange={(query) => browser.changeFilters({ query })}
                        onSearch={scrollToCourses}
                    />
                </div>

                <CourseGroups browser={browser} />
            </Container>

            <CategoryStrip
                allText={t(coursesPage.allCourses)}
                total={courses.filter((course) => getGroup(course) === group).length}
                count={(id) => countCourses(group, 'category', id)}
                chosen={categories.length > 1 ? null : (categories[0] ?? '')}
                onChoose={(id) => browser.changeFilters({ categories: id ? [id] : [] })}
            />

            <div className="course-browser" id="course-browser">
                <Container className="course-browser-container">
                    {/* Left: filters */}
                    <CourseFilters
                        browser={browser}
                        isOpen={isPanelOpen}
                        onClose={() => setIsPanelOpen(false)}
                    />

                    {/* Right: courses */}
                    <div>
                        <CourseToolbar browser={browser} onOpenFilters={() => setIsPanelOpen(true)} />
                        <ActiveFilters browser={browser} />
                        <CourseResults browser={browser} />
                    </div>
                </Container>
            </div>
        </Section>
    );
}
