'use client';

import { useNow } from '../context/BrowserContext';
import { useLanguage } from '../context/LanguageContext';
import { seminarsPage } from '../content/sections';
import { getDescription } from '../utils/places';
import { getVisibleSeminars } from '../utils/seminars';
import { usePageTitle } from '../hooks/usePageTitle';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import EmptyMessage from '../components/EmptyMessage/EmptyMessage';
import PageTitle from '../components/PageTitle/PageTitle';
import Section from '../components/Section/Section';
import SeminarList from '../sections/seminars/SeminarList/SeminarList';

/* /seminars: active upcoming seminars managed from the dashboard (expired ones auto-hide) */
export default function SeminarsPage() {
    const { t } = useLanguage();
    const now = useNow();
    const visibleSeminars = getVisibleSeminars(now);
    const { nothing } = seminarsPage;
    usePageTitle(seminarsPage.pageTitle, getDescription('seminar'));

    return (
        <Section background="light">
            <Container>
                <PageTitle
                    title={t(seminarsPage.title)}
                    highlight={t(seminarsPage.titleHighlight)}
                    text={t(seminarsPage.text)}
                />
                {visibleSeminars.length > 0 ? (
                    <SeminarList items={visibleSeminars} />
                ) : (
                    <EmptyMessage
                        icon="fa-solid fa-chalkboard-user"
                        title={t(nothing.title)}
                        text={t(nothing.text)}
                    >
                        <Button link="/contact">{t(nothing.button)}</Button>
                    </EmptyMessage>
                )}
            </Container>
        </Section>
    );
}
