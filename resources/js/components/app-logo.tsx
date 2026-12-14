import TomSkyShopLogo from '../../assets/Tomskyshop_logo.webp';

interface AppLogoProps {
  hideTextOnMobile?: boolean;
}

export default function AppLogo({ hideTextOnMobile = false }: AppLogoProps) {
  return (
    <div className="flex items-center gap-2.5 sm:gap-3 flex-shrink-0">
      <div className="relative flex-shrink-0">
        <img
          src={TomSkyShopLogo}
          alt="TomSkyShop"
          className="h-9 w-9 sm:h-10 sm:w-10 rounded-lg object-cover shadow-sm shadow-blue-500/20"
        />
      </div>
      <div className={hideTextOnMobile ? 'hidden sm:flex flex-col leading-tight' : 'flex flex-col leading-tight'}>
        <span className="font-black text-base xl:text-xl text-white tracking-wide whitespace-nowrap">
          TOMSKYSHOP
        </span>
        <span className={hideTextOnMobile ? 'hidden xl:block text-xs text-slate-400 whitespace-nowrap' : 'text-xs text-slate-400'}>
          Top Up Game Murah
        </span>
      </div>
    </div>
  );
}
