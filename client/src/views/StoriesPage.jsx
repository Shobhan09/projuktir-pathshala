'use client';

import { useLanguage } from '../context/LanguageContext';
import { storiesPage } from '../content/sections';
import { studentStories } from '../content/siteData';
import { getDescription } from '../utils/places';
import { findCategory, findCourse } from '../utils/courses';
import { usePageTitle } from '../hooks/usePageTitle';
import { useSearchParams } from '../router/router';
import Section from '../components/Section/Section';
import Container from '../components/Container/Container';
import CategoryStrip from '../components/CategoryStrip/CategoryStrip';
import PageTitle from '../components/PageTitle/PageTitle';
import StoryGrid from '../components/StoryGrid/StoryGrid';
import './StoriesPage.css';

const getStories = (id) => studentStories.filter(({ courseId }) => findCategory(findCourse(courseId).category).id === id);

/* /success-stories?category=web shows the videos of one category */
export default function StoriesPage() {
    const { t } = useLanguage();
    const [address, setAddress] = useSearchParams();
    usePageTitle(storiesPage.pageTitle, getDescription('stories'));

    const asked = address.get('category');
    const chosen = asked && getStories(asked).length > 0 ? asked : '';

    return (
        <Section background="light" className="stories-page">
            <Container>
                <PageTitle
                    title={t(storiesPage.title)}
                    highlight={t(storiesPage.titleHighlight)}
                    text={t(storiesPage.text)}
                />
            </Container>

            <CategoryStrip
                allText={t(storiesPage.allStories)}
                total={studentStories.length}
                count={(id) => getStories(id).length}
                hideEmpty
                chosen={chosen}
                onChoose={(id) => setAddress(id ? { category: id } : {}, { replace: true })}
            />

            <Container>
                {/* The key: a new category starts with fresh cards */}
                <StoryGrid key={chosen} stories={chosen ? getStories(chosen) : studentStories} />
            </Container>
        </Section>
    );
}
