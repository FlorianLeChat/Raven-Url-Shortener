import * as m from "#lib/locales/messages.js";
import type { ManageResult } from "#lib/api/manage.js";

/**
 * Outcome of an action run on several items: the ones done, with the answer of the API, and the refusals, the slugs of
 * the links gathered under each reason.
 *
 * @author Claude
 */
export type BulkOutcome<Item, Data> = {
    done: { item: Item; data: Data }[];
    refusals: { reason: string; slugs: string }[];
};

/**
 * Runs an action on items one after the other, since the API changes one a request.
 *
 * @param items Items to change.
 * @param act Sends the change of one item.
 * @param slugOf Reads the slug of the link of an item.
 * @param onstart Called before each item with its position, from 1.
 * @author Claude
 */
export const runInTurn = async <Item, Data>(
    items: Item[],
    act: ( item: Item ) => Promise<ManageResult<Data>>,
    slugOf: ( item: Item ) => string,
    onstart: ( position: number ) => void
): Promise<BulkOutcome<Item, Data>> =>
{
    const done: { item: Item; data: Data }[] = [];
    const reasons = new Map<string, string[]>();

    for ( const [ index, item ] of items.entries() )
    {
        onstart( index + 1 );

        const result = await act( item );

        if ( result.ok )
        {
            done.push( { item, data: result.data } );
            continue;
        }

        const reason = result.error === "network" ? m.common_error_network() : result.error.message;

        reasons.set( reason, [ ...reasons.get( reason ) ?? [], slugOf( item ) ] );
    }

    return { done, refusals: [ ...reasons ].map( ( [ reason, slugs ] ) => ( { reason, slugs: slugs.join( ", " ) } ) ) };
};
