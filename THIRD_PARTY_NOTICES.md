# Third-party notices

The internal signing and CSR configuration helpers are selectively adapted from
[salla/zatca](https://github.com/SallaApp/ZATCA), installed source version 3.0.6,
commit 3db6192d9d5a6f338642b5005daf51b73d63bf11. They are implementation details,
not a compatible public copy of that library. Only the called signing and CSR
configuration code is included. QR image rendering, the tag hierarchy, credential
authentication helpers, unused CSR generation/logging methods, the unused
xmlseclibs dependency, and external fixture/certificate/key files are excluded.
The package QR encoder supplies the same phase 2 TLV fields with strict bounds.

Internal UXML is adapted from the copy bundled by salla/zatca, which incorporates
[josemmo/uxml](https://github.com/josemmo/uxml). The consuming application's lock
identifies josemmo/uxml v0.1.5, commit c902880d176f3626b9ffbd9c5e405f7d5987971f.
Both distributed MIT notices are preserved below.

## License distributed by salla/zatca

The MIT License (MIT)

Copyright (c) 2014 Massimo Lombardo <unwiredbrain@gmail.com>

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

## License distributed by josemmo/uxml

MIT License

Copyright (c) 2020-present José M. Moreno <josemmo@pm.me> (https://github.com/josemmo)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
