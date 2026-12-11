let self = null;
export class CopyText {
    constructor(element = null) {
        self = this;
        this.initCopyText(element);
    }

    initCopyText(element) {
        const textDivs = element ? element.querySelectorAll('.copy-text') : document.querySelectorAll('.copy-text');
        textDivs.forEach(textDiv => {
            textDiv.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const mousePosition = { x: e.clientX, y: e.clientY };
                const text = textDiv.innerText;
                console.log(text);
                navigator.clipboard.writeText(text).then(() => {
                    self.copied(mousePosition);
                });
            });
        });
    }

    copied(mousePosition) {
        const copiedDiv = document.createElement('div');
        copiedDiv.classList.add('copied');
        copiedDiv.innerText = 'Copied!';
        copiedDiv.style.left = mousePosition.x - 16 + 'px';
        copiedDiv.style.top = document.documentElement.scrollTop + mousePosition.y - 16 + 'px';
        copiedDiv.classList.add('show');
        copiedDiv.classList.add('active');
        document.querySelector('.container-fluid').appendChild(copiedDiv);
        setTimeout(() => {
            copiedDiv.remove();
        }, 1000);
    }
}