<footer {{ $attributes->class('px-6 py-5 text-center text-sm font-medium text-[#2F3A45] print:hidden') }}>
    {{ auth()->user()->puskesmas->nama }} - copyright kliksimpus nusantara
    {{ $slot }}
</footer>
