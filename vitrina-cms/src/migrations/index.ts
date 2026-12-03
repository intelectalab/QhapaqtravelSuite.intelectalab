import * as migration_20261201_161703_init from './20261201_161703_init';

export const migrations = [
  {
    up: migration_20261201_161703_init.up,
    down: migration_20261201_161703_init.down,
    name: '20261201_161703_init'
  },
];
