{{--
Component contract:
- Props: none.
- Use for: the data and terms consent of the forms that open an account (privacy_accepted).
--}}
<div>
    <label class="flex items-start gap-3 text-sm text-slate-700">
        <input
            id="privacy_accepted"
            type="checkbox"
            name="privacy_accepted"
            value="1"
            class="mt-1 rounded border-slate-300 text-brand-primary focus:ring-brand-primary"
            @checked(old('privacy_accepted'))
            required
        >
        <span>
            Autorizo el tratamiento de mis datos personales conforme al
            <a href="{{ route('legal.treatment') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">aviso de tratamiento</a>
            y la
            <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">política de privacidad</a>.
            También acepto los
            <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">términos y condiciones</a>.
        </span>
    </label>
    <x-input-error :messages="$errors->get('privacy_accepted')" class="mt-2" />
</div>
