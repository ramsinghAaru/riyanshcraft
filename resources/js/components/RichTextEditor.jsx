import React, { useEffect, useRef, useState } from 'react';
import {
    Bold,
    Code,
    Eraser,
    Heading2,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Redo2,
    Underline,
    Undo2,
} from 'lucide-react';

const ALLOWED_TAGS = new Set([
    'P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'DEL',
    'H2', 'H3', 'H4', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'A', 'SPAN', 'DIV',
]);

export function sanitizeRichHtml(input) {
    const raw = String(input || '').trim();
    if (!raw) return '';
    if (typeof window === 'undefined' || typeof DOMParser === 'undefined') {
        return raw.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
    }

    const doc = new DOMParser().parseFromString(raw, 'text/html');
    const cleanNode = (node) => {
        Array.from(node.childNodes).forEach((child) => {
            if (child.nodeType === Node.TEXT_NODE) return;
            if (child.nodeType !== Node.ELEMENT_NODE) {
                child.remove();
                return;
            }
            const tag = child.tagName.toUpperCase();
            if (!ALLOWED_TAGS.has(tag)) {
                if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'INPUT'].includes(tag)) {
                    child.remove();
                    return;
                }
                const frag = doc.createDocumentFragment();
                while (child.firstChild) frag.appendChild(child.firstChild);
                cleanNode(frag);
                child.replaceWith(frag);
                return;
            }

            Array.from(child.attributes).forEach((attr) => {
                const name = attr.name.toLowerCase();
                if (tag === 'A' && name === 'href') {
                    const val = attr.value.trim();
                    if (!/^(https?:|mailto:|\/)/i.test(val)) {
                        child.removeAttribute('href');
                    } else {
                        child.setAttribute('rel', 'noopener noreferrer');
                        child.setAttribute('target', '_blank');
                    }
                } else if (tag === 'A' && (name === 'target' || name === 'rel')) {
                    // preserved safely
                } else {
                    child.removeAttribute(attr.name);
                }
            });

            cleanNode(child);
        });
    };

    cleanNode(doc.body);
    return doc.body.innerHTML;
}

export function stripHtmlTags(input) {
    return String(input || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
}

export default function RichTextEditor({
    label,
    value = '',
    onChange,
    placeholder = 'Write formatted product details...',
    minHeight = '140px',
    compact = false,
    className = '',
}) {
    const editorRef = useRef(null);
    const [sourceMode, setSourceMode] = useState(false);

    useEffect(() => {
        if (!sourceMode && editorRef.current && editorRef.current.innerHTML !== (value || '')) {
            editorRef.current.innerHTML = value || '';
        }
    }, [value, sourceMode]);

    const exec = (cmd, arg = null) => {
        if (sourceMode || !editorRef.current) return;
        editorRef.current.focus();
        document.execCommand(cmd, false, arg);
        onChange?.(sanitizeRichHtml(editorRef.current.innerHTML));
    };

    const insertLink = () => {
        if (sourceMode) return;
        const url = window.prompt('Enter link URL (https://...)');
        if (!url || !/^(https?:\/\/|mailto:|\/)/i.test(url.trim())) return;
        exec('createLink', url.trim());
    };

    const ToolbarBtn = ({ title, onClick, children }) => (
        <button
            type="button"
            title={title}
            onMouseDown={(e) => {
                e.preventDefault();
                onClick();
            }}
            className="p-1.5 rounded hover:bg-[#E9DFD0]/70 text-[#2C241E] transition"
        >
            {children}
        </button>
    );

    return (
        <div className={`rounded-xl border border-[#D9CBB8] bg-white overflow-hidden ${className}`}>
            <div className="flex flex-wrap items-center justify-between gap-2 bg-[#FAF6F0] border-b border-[#E6DDD0] px-2.5 py-1.5">
                {label && (
                    <span className="text-[11px] font-bold uppercase tracking-wider text-[#7A4B2A] mr-1">
                        {label}
                    </span>
                )}
                <div className="flex flex-wrap items-center gap-0.5">
                    <ToolbarBtn title="Bold" onClick={() => exec('bold')}><Bold className="w-3.5 h-3.5" /></ToolbarBtn>
                    <ToolbarBtn title="Italic" onClick={() => exec('italic')}><Italic className="w-3.5 h-3.5" /></ToolbarBtn>
                    <ToolbarBtn title="Underline" onClick={() => exec('underline')}><Underline className="w-3.5 h-3.5" /></ToolbarBtn>
                    {!compact && (
                        <>
                            <span className="w-px h-4 bg-[#D9CBB8] mx-1" />
                            <ToolbarBtn title="Subheading" onClick={() => exec('formatBlock', '<h3>')}><Heading2 className="w-3.5 h-3.5" /></ToolbarBtn>
                            <ToolbarBtn title="Bullet List" onClick={() => exec('insertUnorderedList')}><List className="w-3.5 h-3.5" /></ToolbarBtn>
                            <ToolbarBtn title="Numbered List" onClick={() => exec('insertOrderedList')}><ListOrdered className="w-3.5 h-3.5" /></ToolbarBtn>
                            <ToolbarBtn title="Quote" onClick={() => exec('formatBlock', '<blockquote>')}><Quote className="w-3.5 h-3.5" /></ToolbarBtn>
                            <ToolbarBtn title="Insert Link" onClick={insertLink}><Link2 className="w-3.5 h-3.5" /></ToolbarBtn>
                        </>
                    )}
                    <span className="w-px h-4 bg-[#D9CBB8] mx-1" />
                    <ToolbarBtn title="Undo" onClick={() => exec('undo')}><Undo2 className="w-3.5 h-3.5" /></ToolbarBtn>
                    <ToolbarBtn title="Redo" onClick={() => exec('redo')}><Redo2 className="w-3.5 h-3.5" /></ToolbarBtn>
                    <ToolbarBtn title="Clear Formatting" onClick={() => exec('removeFormat')}><Eraser className="w-3.5 h-3.5" /></ToolbarBtn>
                    <button
                        type="button"
                        onClick={() => setSourceMode((prev) => !prev)}
                        title="Toggle HTML Source"
                        className={`ml-1 inline-flex items-center gap-1 rounded px-2 py-1 text-[10px] font-bold border ${
                            sourceMode ? 'bg-[#2E4F3E] text-white border-[#2E4F3E]' : 'bg-white text-[#5C4D40] border-[#D9CBB8]'
                        }`}
                    >
                        <Code className="w-3 h-3" /> HTML
                    </button>
                </div>
            </div>

            {sourceMode ? (
                <textarea
                    value={value || ''}
                    onChange={(e) => onChange?.(e.target.value)}
                    placeholder={placeholder}
                    style={{ minHeight }}
                    className="w-full p-3 text-xs font-mono text-slate-800 focus:outline-none"
                />
            ) : (
                <div className="relative">
                    {(!value || value === '<br>' || value === '<p><br></p>') && (
                        <div className="pointer-events-none absolute top-3 left-3.5 text-sm text-[#727974]/70">
                            {placeholder}
                        </div>
                    )}
                    <div
                        ref={editorRef}
                        contentEditable
                        suppressContentEditableWarning
                        onInput={(e) => onChange?.(sanitizeRichHtml(e.currentTarget.innerHTML))}
                        onBlur={(e) => onChange?.(sanitizeRichHtml(e.currentTarget.innerHTML))}
                        style={{ minHeight }}
                        className="w-full p-3.5 text-sm text-[#1B1C1C] leading-relaxed focus:outline-none [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5 [&_h3]:font-serif [&_h3]:text-base [&_h3]:font-semibold [&_blockquote]:border-l-2 [&_blockquote]:border-[#765438] [&_blockquote]:pl-3 [&_a]:text-[#10271D] [&_a]:underline"
                    />
                </div>
            )}
        </div>
    );
}
