import React from 'react';
import { Button } from '@/Components/ui';
import { RotateCcw, Save } from 'lucide-react';

interface SaveBarProps {
    dirty: boolean;
    processing: boolean;
    onSave: () => void;
    onReset: () => void;
    saveLabel?: string;
}

/** Sticky "unsaved changes" bar for settings forms — slides up only when something changed. */
export const SaveBar: React.FC<SaveBarProps> = ({ dirty, processing, onSave, onReset, saveLabel = 'Simpan perubahan' }) => (
    <div className={`save-bar ${dirty ? 'is-visible' : ''}`} role="region" aria-label="Perubahan belum disimpan" aria-hidden={!dirty}>
        <span>
            <i /> Ada perubahan yang belum disimpan
        </span>
        <div>
            <Button type="button" variant="ghost" size="sm" leftIcon={<RotateCcw size={15} />} onClick={onReset} disabled={processing} tabIndex={dirty ? 0 : -1}>
                Batalkan
            </Button>
            <Button type="button" size="sm" leftIcon={<Save size={15} />} onClick={onSave} isLoading={processing} tabIndex={dirty ? 0 : -1}>
                {saveLabel}
            </Button>
        </div>
    </div>
);
