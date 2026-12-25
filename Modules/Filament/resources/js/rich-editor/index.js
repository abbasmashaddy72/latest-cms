import { CheckedList } from './legacy/CheckedList.js';
import { Grid } from './legacy/Grid/Grid.js';
import { GridColumn } from './legacy/Grid/GridColumn.js';
import { GridBuilder } from './legacy/GridBuilder/GridBuilder.js';
import { GridBuilderColumn } from './legacy/GridBuilder/GridBuilderColumn.js';
import { Youtube } from './legacy/Youtube/Youtube.js';
import { Vimeo } from './legacy/Vimeo/Vimeo.js';
import { Video } from './legacy/Video.js';

export default () =>
    window.FilamentRichEditor.tiptap.core.Extension.create({
        name: 'insure360LegacyContent',
        addExtensions() {
            return [CheckedList, Grid, GridColumn, GridBuilder, GridBuilderColumn, Youtube, Vimeo, Video];
        },
    });
