import { createJimp } from '@jimp/core';
import { methods as crop } from '@jimp/plugin-crop';
import { methods as flip } from '@jimp/plugin-flip';
import { methods as resize } from '@jimp/plugin-resize';
import { methods as rotate } from '@jimp/plugin-rotate';
import { methods as color } from '@jimp/plugin-color';
import { methods as blur } from '@jimp/plugin-blur';

/** Uses Jimp's official custom build; native browser codecs supply PNG/JPEG/WebP pixels. */
export const Jimp = createJimp({ plugins: [crop, flip, resize, rotate, color, blur], formats: [] });
