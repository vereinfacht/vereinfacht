import { getTranslations } from 'next-intl/server';
import { listTaxAccounts } from '@/actions/taxAccounts/list';
import MessageBox from '@/app/components/MessageBox';
import { itemsPerPage } from '@/services/api-endpoints';
import { WithSearchParams } from '@/types/params';
import { TTaxAccountDeserialized } from '@/types/resources';
import {
    ListTaxAccountSearchParamsType,
    loadListTaxAccountsSearchParams,
} from '@/utils/search-params';
import { deserialize, DocumentObject } from 'jsonapi-fractal';
import TaxAccountsTable from './_components/tax-accounts-table';
import TableToolbarActions from '../components/TableToolbarActions';
import { TextLink } from '@/app/components/TextLink';

async function getTaxAccountsFromApi(params: ListTaxAccountSearchParamsType) {
    const response = await listTaxAccounts({
        sort: params.sort ?? undefined,
        page: { size: itemsPerPage, number: params.page },
        filter: {
            taxAccountChart: false,
        },
    });

    return response || [];
}

export default async function Page({ searchParams }: WithSearchParams) {
    const t = await getTranslations();
    const params = await loadListTaxAccountsSearchParams(searchParams);
    const response = await getTaxAccountsFromApi(params);
    const taxAccounts = deserialize(
        response as DocumentObject,
    ) as TTaxAccountDeserialized[];
    const meta = (response as any).meta;
    const totalPages = (meta?.page?.lastPage as number) ?? 1;

    return (
        <>
            <TableToolbarActions createHref="/admin/tax-accounts/create" />
            <MessageBox
                className="col-span-2 mb-4"
                preset="hint"
                message={t.rich('tax_account.custom_hint', {
                    link: (chunks) => (
                        <TextLink href="/admin/club#taxAccountChartSource">
                            {chunks}
                        </TextLink>
                    ),
                })}
            />
            <TaxAccountsTable
                taxAccounts={taxAccounts}
                totalPages={totalPages}
            />
        </>
    );
}
