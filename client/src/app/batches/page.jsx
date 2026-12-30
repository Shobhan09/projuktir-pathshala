import { pageInfo, sectionTitle } from '../../server/pageInfo';
import ShownPage from '../../server/ShownPage';
import BatchesPage from '../../views/BatchesPage';

export const generateMetadata = pageInfo(sectionTitle('batchesPage'), 'batches');

export default function Page() {
    return (
        <ShownPage page="batches">
            <BatchesPage />
        </ShownPage>
    );
}
