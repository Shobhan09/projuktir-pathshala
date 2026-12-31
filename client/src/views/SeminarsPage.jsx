'use client';

import { useLanguage } from '../context/LanguageContext';
import { seminarsPage } from '../content/sections';
import { seminars } from '../content/siteData';
import { getDescription } from '../utils/places';
import { usePageTitle } from '../hooks/usePageTitle';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import EmptyMessage from '../components/EmptyMessage/EmptyMessage';
import PageTitle from '../components/PageTitle/PageTitle';
import Section from '../components/Section/Section';
import SeminarList from '../sections/seminars/SeminarList/SeminarList';

/* /seminars: all upcoming and past free seminars managed from the dashboard */
export default function SeminarsPage() {
    const { t } = useLanguage();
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
                {seminars.length > 0 ? (
                    <SeminarList items={seminars} />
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
