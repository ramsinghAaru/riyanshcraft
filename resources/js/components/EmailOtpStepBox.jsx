import React from 'react';
import { MailCheck } from 'lucide-react';

export default function EmailOtpStepBox({
    email,
    expiresInMinutes = 15,
    otp,
    onOtpChange,
    devHint,
    cooldown = 0,
    busy = false,
    onResend,
    onBack,
    backLabel = 'Edit Details',
    submitLabel = 'Verify OTP & Continue →',
    extraFields = null,
}) {
    return (
        <div className="space-y-4">
            <div className="rounded-xl bg-[#FAF6F0] border border-[#D9CBB8] p-4 flex items-start gap-3 text-xs text-[#424844]">
                <MailCheck className="w-5 h-5 text-[#10271D] shrink-0 mt-0.5" />
                <div>
                    <div className="font-semibold text-[#10271D]">6-Digit Email OTP Verification</div>
                    <p className="mt-0.5">
                        Enter the 6-digit code sent to {email ? <strong>{email}</strong> : 'your registered email address'}. Valid for {expiresInMinutes} minutes.
                    </p>
                </div>
            </div>

            {devHint && (
                <div className="rounded border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                    Local Sandbox Email OTP: <strong className="font-mono">{devHint}</strong>
                </div>
            )}

            <div>
                <div className="flex items-center justify-between mb-1.5">
                    <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844]">
                        6-Digit Email OTP *
                    </label>
                    <button
                        type="button"
                        disabled={busy || cooldown > 0}
                        onClick={onResend}
                        className="text-[11px] font-semibold text-[#765438] hover:text-[#10271D] underline disabled:opacity-50"
                    >
                        {cooldown > 0 ? `Resend OTP in ${cooldown}s` : 'Resend Email OTP'}
                    </button>
                </div>
                <input
                    type="text"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    required
                    value={otp}
                    onChange={(e) => onOtpChange(e.target.value.replace(/\D/g, '').slice(0, 6))}
                    placeholder="Enter 6-digit code"
                    className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-3 text-base font-mono tracking-[0.35em] text-center focus:outline-none focus:border-[#263D32]"
                />
            </div>

            {extraFields}

            <div className="flex flex-wrap gap-2.5 pt-1">
                {onBack && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={onBack}
                        className="px-4 py-3 rounded border border-[#E9DFD0] bg-white text-xs font-semibold text-[#424844] hover:border-[#765438]"
                    >
                        ← {backLabel}
                    </button>
                )}
                <button
                    type="submit"
                    disabled={busy}
                    className="flex-1 rounded bg-[#10271D] text-white py-3 px-5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60 transition"
                >
                    {busy ? 'Verifying...' : submitLabel}
                </button>
            </div>
        </div>
    );
}
