'use client';

import { useLanguage } from '../context/LanguageContext';
import { batchesPage } from '../content/sections';
import { getDescription } from '../utils/places';
import { usePageTitle } from '../hooks/usePageTitle';
import { getOpenBatches } from '../utils/courses';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import EmptyMessage from '../components/EmptyMessage/EmptyMessage';
import PageTitle from '../components/PageTitle/PageTitle';
import Section from '../components/Section/Section';
import BatchList from '../sections/batches/BatchList/BatchList';

/* /batches: every batch with open admission */
export default function BatchesPage() {
    const { t } = useLanguage();
    const openBatches = getOpenBatches();
    const { nothing } = batchesPage;
    usePageTitle(batchesPage.pageTitle, getDescription('batches'));

    return (
        <Section background="light">
            <Container>
                <PageTitle
                    title={t(batchesPage.title)}
                    highlight={t(batchesPage.titleHighlight)}
                    text={t(batchesPage.text)}
                />
                {openBatches.length > 0 ? (
                    <BatchList openBatches={openBatches} />
                ) : (
                    <EmptyMessage icon="fa-regular fa-calendar" title={t(nothing.title)} text={t(nothing.text)}>
                        <Button link="/contact">{t(nothing.button)}</Button>
                    </EmptyMessage>
                )}
            </Container>
        </Section>
    );
}
