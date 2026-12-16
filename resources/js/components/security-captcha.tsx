import { Input } from '@/components/ui/input';
import axios from 'axios';
import { CheckCircle2, Loader2, RefreshCw, ShieldCheck } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface SecurityCaptchaProps {
  siteKey?: string;
  value: string;
  onChange: (token: string) => void;
  error?: string;
  refreshKey?: number;
}

declare global {
  interface Window {
    turnstile?: {
      render: (
        container: HTMLElement,
        options: {
          sitekey: string;
          callback: (token: string) => void;
          'expired-callback'?: () => void;
          theme?: 'dark' | 'light';
        },
      ) => string;
      reset: (widgetId?: string) => void;
    };
  }
}

export function SecurityCaptcha({ siteKey = '', value, onChange, error, refreshKey = 0 }: SecurityCaptchaProps) {
  const cleanSiteKey = siteKey.trim();
  const turnstileRef = useRef<HTMLDivElement>(null);
  const widgetIdRef = useRef<string | null>(null);

  const [checked, setChecked] = useState(false);
  const [loadingChallenge, setLoadingChallenge] = useState(false);
  const [challengeId, setChallengeId] = useState('');
  const [question, setQuestion] = useState('');
  const [answer, setAnswer] = useState('');

  const fetchLocalChallenge = useCallback(async () => {
    setLoadingChallenge(true);
    setAnswer('');
    onChange('');
    try {
      const { data } = await axios.get('/security/anti-bot-challenge', {
        headers: { Accept: 'application/json' },
      });
      if (data.mode === 'local' && data.challenge_id) {
        setChallengeId(String(data.challenge_id));
        setQuestion(String(data.question ?? ''));
      }
    } catch {
      setQuestion('Gagal memuat tantangan keamanan. Klik muat ulang.');
    } finally {
      setLoadingChallenge(false);
    }
  }, [onChange]);

  // Mode 1: Cloudflare Turnstile Widget bila TURNSTILE_SITE_KEY terisi
  useEffect(() => {
    if (!cleanSiteKey || !turnstileRef.current) return;

    const renderWidget = () => {
      if (window.turnstile && turnstileRef.current && !widgetIdRef.current) {
        widgetIdRef.current = window.turnstile.render(turnstileRef.current, {
          sitekey: cleanSiteKey,
          theme: 'dark',
          callback: (token: string) => onChange(token),
          'expired-callback': () => onChange(''),
        });
      }
    };

    if (window.turnstile) {
      renderWidget();
      return;
    }

    const existing = document.querySelector('script[data-cf-turnstile="1"]');
    if (existing) {
      existing.addEventListener('load', renderWidget);
      return;
    }

    const script = document.createElement('script');
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.defer = true;
    script.dataset.cfTurnstile = '1';
    script.onload = renderWidget;
    document.head.appendChild(script);
  }, [cleanSiteKey, onChange]);

  // Reset saat refreshKey berubah (misal setelah submit gagal / sukses supaya token sekali pakai diperbarui)
  useEffect(() => {
    if (refreshKey === 0) return;

    if (cleanSiteKey) {
      onChange('');
      if (window.turnstile && widgetIdRef.current) {
        window.turnstile.reset(widgetIdRef.current);
      }
      return;
    }

    if (checked) {
      void fetchLocalChallenge();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [refreshKey]);

  const handleToggleCheckbox = () => {
    if (checked) {
      setChecked(false);
      setChallengeId('');
      setQuestion('');
      setAnswer('');
      onChange('');
      return;
    }
    setChecked(true);
    void fetchLocalChallenge();
  };

  const handleAnswerChange = (rawVal: string) => {
    setAnswer(rawVal);
    const trimmed = rawVal.trim();
    if (challengeId && /^-?\d+$/.test(trimmed)) {
      onChange(`local:${challengeId}:${trimmed}`);
    } else {
      onChange('');
    }
  };

  if (cleanSiteKey) {
    return (
      <div className="space-y-1.5 min-w-0 max-w-full">
        <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-3 overflow-x-auto max-w-full">
          <div ref={turnstileRef} />
        </div>
        {error && <div className="text-xs text-red-400 break-words">{error}</div>}
      </div>
    );
  }

  return (
    <div className="space-y-1.5 min-w-0 max-w-full">
      <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-3.5 text-white min-w-0">
        <div className="flex items-center justify-between gap-3 min-w-0">
          <button
            type="button"
            onClick={handleToggleCheckbox}
            className="flex min-w-0 items-center gap-3 text-left cursor-pointer"
          >
            <div
              className={`flex h-6 w-6 items-center justify-center rounded-md border transition ${
                value
                  ? 'border-emerald-400 bg-emerald-500/20 text-emerald-400'
                  : checked
                    ? 'border-blue-400 bg-blue-500/20 text-blue-300'
                    : 'border-slate-600 bg-[#232631]'
              }`}
            >
              {loadingChallenge ? (
                <Loader2 className="h-3.5 w-3.5 animate-spin text-blue-400" />
              ) : value ? (
                <CheckCircle2 className="h-4 w-4 text-emerald-400" />
              ) : checked ? (
                <div className="h-2.5 w-2.5 rounded-sm bg-blue-400" />
              ) : null}
            </div>
            <div>
              <div className="text-xs sm:text-sm font-semibold text-white">Verifikasi Anti-Bot</div>
              <div className="text-[11px] text-[#8a8f9e]">
                {value ? 'Terverifikasi siap dikirim (token sekali pakai)' : 'Centang untuk memverifikasi bahwa Anda manusia'}
              </div>
            </div>
          </button>

          <div className="flex flex-col items-end flex-shrink-0 text-[10px] text-[#8a8f9e]">
            <ShieldCheck className="h-5 w-5 text-cyan-400" />
            <span>Anti-Spam</span>
          </div>
        </div>

        {checked && (
          <div className="mt-3 flex flex-col sm:flex-row sm:items-center gap-2 border-t border-[#2a2d39] pt-3">
            <div className="flex-1 text-xs font-medium text-cyan-200">
              {loadingChallenge ? 'Memuat soal keamanan...' : question}
            </div>
            <div className="flex items-center gap-2">
              <Input
                type="number"
                inputMode="numeric"
                value={answer}
                disabled={loadingChallenge || !challengeId}
                onChange={(e) => handleAnswerChange(e.target.value)}
                placeholder="Jawaban"
                className="h-8 w-28 bg-[#232631] border-[#2a2d39] text-white text-xs"
              />
              <button
                type="button"
                onClick={() => void fetchLocalChallenge()}
                title="Ganti soal baru"
                className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-[#2a2d39] bg-[#232631] text-slate-300 hover:text-white cursor-pointer"
              >
                <RefreshCw className="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
        )}
      </div>
      {error && <div className="text-xs text-red-400">{error}</div>}
    </div>
  );
}
